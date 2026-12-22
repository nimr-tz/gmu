<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;

/** An email GMU writes to many people: a draft, then on its way, then sent. */
class EmailMessage extends Model
{
    use LogsActivity;

    public const DRAFT = 'draft';
    public const SENDING = 'sending';
    public const SENT = 'sent';

    protected $fillable = ['subject', 'greeting', 'greet_by_name', 'body', 'button_label', 'button_url', 'reply_to', 'audience', 'status', 'created_by', 'sent_by', 'sent_at'];

    protected $casts = ['audience' => 'array', 'sent_at' => 'datetime', 'greet_by_name' => 'boolean'];

    protected $attributes = ['greet_by_name' => true];

    /** The audit register keeps what was sent and by whom, not every edit of a draft. */
    protected function auditableFields(): array
    {
        return ['subject', 'status', 'sent_by'];
    }

    public function auditLabel(): string
    {
        return 'Email: ' . ($this->subject ?: 'no subject');
    }

    public function recipients()
    {
        return $this->hasMany(EmailRecipient::class);
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sent_by')->withTrashed();
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    /** The opening line for one person: "Dear Dr Neema Mosha,", "Habari," or, with nobody to name, "Dear colleague,". */
    public function greetingFor(?string $name): string
    {
        $word = rtrim(trim((string) $this->greeting), " ,") ?: 'Dear';
        $name = $this->greet_by_name ? trim((string) $name) : '';
        if ($name === '' && mb_strtolower($word) === 'dear') {
            $name = 'colleague';
        }

        return trim($word . ' ' . $name) . ',';
    }

    /** The body as [kind, lines]: 'p' a paragraph, 'ul' a list written with "- " at the start of each line. */
    public function blocks(): array
    {
        $blocks = [];
        foreach (preg_split('/\R/u', trim((string) $this->body)) as $line) {
            $line = trim($line);
            $kind = $line === '' ? null : (preg_match('/^[-•*]\s+/u', $line) ? 'ul' : 'p');
            if ($kind && $blocks && end($blocks)[0] === $kind) {
                $blocks[array_key_last($blocks)][1][] = $line;
            } else {
                $blocks[] = [$kind, [$line]];
            }
        }

        return array_values(array_map(
            fn ($b) => [$b[0], array_map(fn ($l) => $b[0] === 'ul' ? preg_replace('/^[-•*]\s+/u', '', $l) : $l, $b[1])],
            array_filter($blocks, fn ($b) => $b[0] !== null),
        ));
    }

    /** One line of the body as safe HTML, with web addresses made into links. */
    public static function html(string $line): string
    {
        return preg_replace_callback('~https?://[^\s<>"]+[^\s<>".,;:!?)\']~u',
            fn ($m) => '<a href="' . $m[0] . '" style="color:#1D4FC4;">' . $m[0] . '</a>', e($line));
    }
}
