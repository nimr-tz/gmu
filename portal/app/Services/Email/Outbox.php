<?php

namespace App\Services\Email;

use App\Mail\OfficeMessage;
use App\Models\EmailMessage;
use App\Models\EmailRecipient;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends GMU's messages, one copy to each person, so nobody sees anyone else's address. Sending
 * writes down who gets it; the copies then go a batch at a time (gmu:send-emails, every minute),
 * so a mail server that limits its senders is not flooded and a restart loses nothing.
 */
class Outbox
{
    /** How many go straight after the page is sent back, before the minute job takes over. */
    private const FIRST_BATCH = 10;

    public function __construct(private AddressBook $book, private Notifier $notifier) {}

    /** Fix who gets it and start. Returns how many people that is. */
    public function send(EmailMessage $message, User $by): int
    {
        $count = DB::transaction(function () use ($message, $by) {
            $message = EmailMessage::lockForUpdate()->findOrFail($message->id);
            if (! $message->isDraft()) {
                throw new \DomainException('This email has already been sent.');
            }

            $contacts = $this->book->recipients($message->audience ?? [])->with('user')->get();
            if ($contacts->isEmpty()) {
                throw new \DomainException('Nobody would get this email. Choose who it is for.');
            }

            foreach ($contacts->chunk(200) as $chunk) {
                EmailRecipient::insert($chunk->map(fn ($c) => [
                    'email_message_id' => $message->id,
                    'email_contact_id' => $c->id,
                    'name'             => $c->displayName(),
                    'email'            => $c->email,
                    'status'           => 'waiting',
                    'was_new'          => ! $c->signedIn(),
                    'created_at'       => now(),
                    'updated_at'       => now(),
                ])->all());
            }
            $message->update(['status' => EmailMessage::SENDING, 'sent_by' => $by->id, 'sent_at' => now()]);

            return $contacts->count();
        });

        $this->startSoon();

        return $count;
    }

    /** Put the copies that failed back in the queue. */
    public function retry(EmailMessage $message): int
    {
        $n = $message->recipients()->where('status', 'failed')->update(['status' => 'waiting', 'error' => null]);
        if ($n) {
            $message->update(['status' => EmailMessage::SENDING]);
            $this->startSoon();
        }

        return $n;
    }

    /** Send no more copies. Those already gone cannot be called back. */
    public function stop(EmailMessage $message): int
    {
        $n = $message->recipients()->where('status', 'waiting')->update(['status' => 'stopped']);
        $this->finish();

        return $n;
    }

    /** Send up to this many waiting copies. Safe to run twice at once: each copy is claimed first. */
    public function deliver(int $limit): int
    {
        // A copy cut off half way may or may not have gone, so it is never sent again on its own.
        EmailRecipient::where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))
            ->update(['status' => 'failed', 'error' => 'Interrupted while sending. It may have arrived.']);

        $sent = 0;
        foreach (EmailRecipient::where('status', 'waiting')->orderBy('id')->limit($limit)->pluck('id') as $id) {
            if (! EmailRecipient::whereKey($id)->where('status', 'waiting')->update(['status' => 'sending'])) {
                continue;
            }
            $copy = EmailRecipient::with(['message', 'contact.user'])->find($id);
            $contact = $copy->contact;
            if ($contact?->opted_out_at) {
                $copy->update(['status' => 'stopped', 'error' => 'Asked not to be emailed']);
                continue;
            }

            // The same words in their portal notifications, once, for those with an account.
            if (! $copy->notified && $contact?->user) {
                $this->notifier->send($contact->user, 'gmu_message', $copy->message->subject, $copy->message->body, $copy->message);
                $copy->update(['notified' => true]);
            }

            try {
                Mail::to($copy->email)->send(new OfficeMessage($copy->message, $copy->name, $contact));
                $copy->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);
                $sent++;
            } catch (Throwable $e) {
                Log::warning('GMU email not sent', ['message_id' => $copy->email_message_id, 'recipient_id' => $copy->id, 'reason' => $e->getMessage()]);
                $copy->update(['status' => 'failed', 'error' => mb_strimwidth($e->getMessage(), 0, 490, '…')]);
            }
        }
        $this->finish();

        return $sent;
    }

    private function finish(): void
    {
        EmailMessage::where('status', EmailMessage::SENDING)
            ->whereDoesntHave('recipients', fn ($q) => $q->whereIn('status', ['waiting', 'sending']))
            ->get()->each(fn (EmailMessage $m) => $m->update(['status' => EmailMessage::SENT]));
    }

    /** The first copies go once the page has been sent back, as the seed grant's emails do. */
    private function startSoon(): void
    {
        if (! app()->runningInConsole()) {
            app()->terminating(fn () => $this->deliver(self::FIRST_BATCH));
        }
    }
}
