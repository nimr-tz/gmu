<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\OfficeMessage;
use App\Models\EmailContact;
use App\Models\EmailList;
use App\Models\EmailMessage;
use App\Models\Seed\SeedCall;
use App\Services\Email\AddressBook;
use App\Services\Email\CallGroups;
use App\Services\Email\Outbox;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** The email manager's messages: write one, choose who gets it, send it, and see what became of it. */
class EmailsController extends Controller
{
    /** More typed addresses than this go on a list. */
    private const TYPED_AT_MOST = 100;

    public function __construct(private AddressBook $book, private Outbox $outbox, private CallGroups $groups) {}

    public function index()
    {
        $this->book->sync();

        return view('admin.emails.index', [
            'drafts'   => EmailMessage::where('status', EmailMessage::DRAFT)->with('author')->latest('updated_at')->get(),
            'messages' => EmailMessage::where('status', '!=', EmailMessage::DRAFT)->with('sender')
                ->withCount([
                    'recipients',
                    'recipients as gone_count'    => fn ($q) => $q->where('status', 'sent'),
                    'recipients as failed_count'  => fn ($q) => $q->where('status', 'failed'),
                    'recipients as waiting_count' => fn ($q) => $q->whereIn('status', ['waiting', 'sending']),
                ])->latest('sent_at')->latest('id')->paginate(20),
            'people'   => EmailContact::current()->count(),
            'lists'    => EmailList::withCount(['contacts' => fn ($q) => $q->reachable()])->orderBy('name')->get(),
        ]);
    }

    /** A new message, to a list (?list=) or to those who applied to a call (?call=), if one was chosen. */
    public function create(Request $request)
    {
        return $this->form(new EmailMessage([
            'reply_to' => $request->user()->email,
            'audience' => ['lists' => array_filter([(int) $request->query('list')]), 'calls' => [(int) $request->query('call') . ':applied']],
        ]));
    }

    public function store(Request $request)
    {
        return $this->save($request, new EmailMessage(['created_by' => $request->user()->id]));
    }

    public function show(Request $request, EmailMessage $email)
    {
        if ($email->isDraft()) {
            return $this->form($email);
        }
        $this->book->sync();

        $show = $request->query('show');
        $counts = $email->recipients()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('admin.emails.show', [
            'email'      => $email,
            'counts'     => $counts,
            'to'         => $this->book->describe($email->audience ?? []),
            'total'      => $counts->sum(),
            'waiting'    => ($counts['waiting'] ?? 0) + ($counts['sending'] ?? 0),
            'show'       => $show,
            'recipients' => $email->recipients()->with('contact.user')
                ->when($show === 'failed', fn ($q) => $q->where('status', 'failed'))
                ->when($show === 'waiting', fn ($q) => $q->whereIn('status', ['waiting', 'sending']))
                ->orderByRaw("case status when 'failed' then 0 when 'sending' then 1 when 'waiting' then 2 else 3 end")->orderBy('name')->orderBy('email')
                ->paginate(50)->withQueryString(),
        ]);
    }

    public function update(Request $request, EmailMessage $email)
    {
        abort_unless($email->isDraft(), 409, 'This email has already been sent.');

        return $this->save($request, $email);
    }

    public function destroy(EmailMessage $email)
    {
        abort_unless($email->isDraft(), 409, 'A sent email stays on record.');
        $email->delete();

        return redirect()->route('admin.emails.index')->with('success', 'The draft is deleted.');
    }

    /** What the message will look like and how many people get it, while it is being written. */
    public function preview(Request $request)
    {
        [$message, $parsed] = $this->read($request, new EmailMessage);
        $named = $this->book->named($message->audience);
        $ids = $this->book->recipients($message->audience);

        // Addresses typed in just now are not in the book yet, so they are counted by address.
        $typed = array_keys($parsed['people']);
        $known = EmailContact::whereIn('email', $typed)->get()->keyBy('email');
        $chosen = $typed ? (clone $ids)->whereIn('email', $typed)->pluck('email')->all() : [];
        $extra = collect($typed)->reject(fn ($e) => in_array($e, $chosen, true))
            ->filter(fn ($e) => ! ($c = $known[$e] ?? null) || EmailContact::whereKey($c->id)->reachable()->exists());

        $count = (clone $ids)->count();
        $first = (clone $ids)->with('user')->orderBy('id')->first();

        // Opened as the first person will get it; until somebody is chosen, no name is made up.
        $name = $first ? $first->displayName() : ($extra->isNotEmpty() ? $parsed['people'][$extra->first()]['name'] : '(their name)');

        return response()->json([
            'count'  => $count + $extra->count(),
            'optout' => $named->whereNotNull('opted_out_at')->count(),
            'unread' => $parsed['unread'],
            'to'     => [...$this->book->describe($message->audience), ...($typed ? [count($typed) . ' typed in'] : [])],
            'html'   => (new OfficeMessage($message, $name))->render(),
        ]);
    }

    /** Who is in one group of a call, to read before writing to them. */
    public function callNames(SeedCall $call, string $group)
    {
        abort_unless(isset(CallGroups::GROUPS[$group]) && $call->status !== 'draft', 404);
        $this->book->sync();

        return response()->json($this->groups->names($call, $group)
            ->map(fn (EmailContact $c) => ['name' => $c->displayName() ?? $c->email, 'about' => $c->centreName(), 'stopped' => $c->opted_out_at !== null]));
    }

    public function retry(EmailMessage $email)
    {
        $n = $this->outbox->retry($email);

        return back()->with($n ? 'success' : 'error', $n ? 'Trying ' . $n . ' ' . Str::plural('email', $n) . ' again.' : 'Nothing failed, so there is nothing to try again.');
    }

    public function stop(EmailMessage $email)
    {
        $n = $this->outbox->stop($email);

        return back()->with('success', $n ? $n . ' ' . Str::plural('email', $n) . ' will not be sent. Those already gone cannot be called back.' : 'Every email had already gone.');
    }

    /** A new draft with the same words, to the same people. */
    public function again(Request $request, EmailMessage $email)
    {
        $draft = EmailMessage::create($email->only(['subject', 'greeting', 'greet_by_name', 'body', 'button_label', 'button_url', 'audience'])
            + ['reply_to' => $request->user()->email, 'created_by' => $request->user()->id]);

        return redirect()->route('admin.emails.show', $draft)->with('success', 'A copy is ready as a draft. Nothing has been sent.');
    }

    private function form(EmailMessage $email)
    {
        $this->book->sync();
        $audience = AddressBook::audience(old('audience', $email->audience));

        return view('admin.emails.edit', [
            'email'    => $email,
            'audience' => $audience,
            'lists'    => EmailList::withCount(['contacts' => fn ($q) => $q->reachable()])->orderBy('name')->get(),
            'roles'    => $this->book->roles(),
            'calls'    => $this->groups->calls(),
            'everyone' => EmailContact::reachable()->count(),
            'picked'   => EmailContact::with('user')->whereIn('id', $audience['people'])->get()->sortBy(fn ($c) => mb_strtolower($c->displayName() ?? $c->email))->values(),
        ]);
    }

    private function save(Request $request, EmailMessage $email)
    {
        $do = $request->input('do');
        $going = in_array($do, ['test', 'send'], true);
        $request->validate([
            'subject'      => [$going ? 'required' : 'nullable', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'greeting'     => ['nullable', 'string', 'max:60', 'not_regex:/[\r\n]/'],
            'body'         => [$going ? 'required' : 'nullable', 'string', 'max:20000'],
            'button_label' => ['nullable', 'string', 'max:60', 'required_with:button_url'],
            'button_url'   => ['nullable', 'url:http,https', 'max:500', 'required_with:button_label'],
            'reply_to'     => ['nullable', 'email', 'max:255'],
            'audience'     => ['nullable', 'array'],
            'extra'        => ['nullable', 'string', 'max:100000'],
        ], [
            'subject.required' => 'Give the email a subject.',
            'body.required'    => 'Write the message.',
            'button_label.required_with' => 'Say what the button does, or remove its web address.',
            'button_url.required_with'   => 'Give the button a web address, or remove its words.',
            'button_url.url'   => 'The button needs a full web address, starting with https://.',
        ]);

        [$email, $parsed] = $this->read($request, $email);
        if ($parsed['people']) {
            // Addresses typed for this message join the address book, so there is one place for everyone.
            // Many at once go on a list of their own: the page can only show and send back so many names.
            $many = count($parsed['people']) > self::TYPED_AT_MOST;
            $list = $many ? EmailList::firstOrCreate(['name' => 'List of ' . now()->format('j M Y H:i:s')]) : null;
            $ids = $this->book->add($parsed['people'], $list?->id, $request->user())['ids'];
            $email->audience = AddressBook::audience(($list
                ? ['lists' => [...$email->audience['lists'], $list->id]]
                : ['people' => [...$email->audience['people'], ...$ids]]) + $email->audience);
        }
        $email->save();
        $here = redirect()->route('admin.emails.show', $email);

        if ($parsed['unread']) {
            return $here->withInput(['extra' => implode("\n", $parsed['unread'])] + $request->except('extra', 'audience'))
                ->with('error', 'Saved, but nothing was sent: no email address could be read in "' . implode('", "', array_slice($parsed['unread'], 0, 3)) . '".');
        }

        if ($do === 'bring') {
            return redirect()->route('admin.emails.people.create', ['email' => $email->id]);
        }

        if ($do === 'test') {
            try {
                Mail::to($request->user()->email)->send(new OfficeMessage($email, $request->user()->name));
            } catch (\Throwable $e) {
                Log::warning('Test email not sent', ['message_id' => $email->id, 'reason' => $e->getMessage()]);

                return $here->with('error', 'Saved, but the test could not be sent. The mail server said: ' . Str::limit($e->getMessage(), 200));
            }

            return $here->with('success', 'Saved, and a test is on its way to ' . $request->user()->email . '. Nobody else got it.');
        }

        if ($do === 'send') {
            // They agreed to a number of people; if it has moved since, they agree again.
            $now = $this->book->recipients($email->audience)->count();
            if ($now !== (int) $request->input('expect')) {
                return $here->with('error', 'Nothing was sent. It would now go to ' . $now . ' ' . Str::plural('person', $now) . ', not ' . (int) $request->input('expect') . '. Check who gets it, then send again.');
            }
            try {
                $count = $this->outbox->send($email, $request->user());
            } catch (\DomainException $e) {
                return $here->with('error', $e->getMessage());
            }

            return $here->with('success', 'On its way to ' . $count . ' ' . Str::plural('person', $count) . '.');
        }

        return $here->with('success', 'Draft saved. Nothing has been sent.');
    }

    /** The message as typed, and the addresses typed for it. */
    private function read(Request $request, EmailMessage $email): array
    {
        $this->book->sync();
        $text = fn (string $key) => is_string($v = $request->input($key)) && trim($v) !== '' ? trim($v) : null;
        $email->fill([
            'subject'      => $text('subject'),
            'greeting'     => $text('greeting'),
            'greet_by_name' => $request->boolean('greet_by_name', true),
            'body'         => $text('body'),
            'button_label' => $text('button_label'),
            'button_url'   => $text('button_url'),
            'reply_to'     => $text('reply_to'),
            'audience'     => AddressBook::audience((array) $request->input('audience', [])),
        ]);

        return [$email, $this->book->parse((string) $text('extra'))];
    }
}
