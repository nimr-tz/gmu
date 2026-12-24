<?php

namespace App\Services\Email;

use App\Models\EmailContact;
use App\Models\EmailList;
use App\Models\Role;
use App\Models\User;
use App\Support\RoleLook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Who GMU can write to: any list it brings in, for whatever purpose, and everyone with a portal account.
 */
class AddressBook
{
    public function __construct(private CallGroups $groups) {}

    /**
     * Bring the portal's people in, and tie an address GMU added to the account of whoever has
     * since signed in with it. Run before the book is shown or used.
     */
    public function sync(): void
    {
        User::where('is_active', true)->whereNotNull('email')
            ->whereNotIn('id', EmailContact::whereNotNull('user_id')->select('user_id'))
            ->each(function (User $user) {
                $email = mb_strtolower(trim($user->email));
                $contact = EmailContact::firstOrCreate(['email' => $email], ['name' => $user->name, 'centre' => $user->research_center]);
                if ($contact->user_id === null || ! User::whereKey($contact->user_id)->exists()) {
                    $contact->update(['user_id' => $user->id]);
                }
            });

        // NREIMS owns the address, so follow it when it changes there. The old address may already be
        // in the book as someone GMU added: the account's own entry gives way to neither, and stays put.
        EmailContact::query()->join('users', 'users.id', '=', 'email_contacts.user_id')
            ->whereNull('users.deleted_at')->whereRaw('lower(users.email) <> email_contacts.email')
            ->get(['email_contacts.id', 'users.email as current_email'])
            ->each(function ($row) {
                $email = mb_strtolower(trim($row->current_email));
                if (! EmailContact::where('email', $email)->exists()) {
                    EmailContact::whereKey($row->id)->update(['email' => $email]);
                }
            });
    }

    /**
     * Read pasted text or an uploaded file: a line for each person, in whatever order it comes
     * ("Dr Rose Kitali, rose@nimr.or.tz, Mwanza Centre", cells copied from Excel, or
     * "Rose Kitali <rose@nimr.or.tz>"), or several addresses on one line.
     *
     * @return array{people: array<string, array{email:string,name:?string,centre:?string}>, unread: list<string>}
     */
    public function parse(string $text): array
    {
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252'); // a CSV saved by Excel
        }
        $text = preg_replace('/^\x{FEFF}/u', '', $text);

        $people = $unread = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $found = $this->readLine($line);
            if (! $found) {
                // The heading row of a spreadsheet is not a mistake.
                if (! preg_match('/\be-?mails?\b/iu', $line)) {
                    $unread[] = mb_strimwidth($line, 0, 120, '…');
                }
                continue;
            }
            foreach ($found as $person) {
                $old = $people[$person['email']] ?? [];
                $people[$person['email']] = ['email' => $person['email'], 'name' => $person['name'] ?? $old['name'] ?? null, 'centre' => $person['centre'] ?? $old['centre'] ?? null];
            }
        }

        return ['people' => $people, 'unread' => $unread];
    }

    /** @return list<array{email:string,name:?string,centre:?string}> */
    private function readLine(string $line): array
    {
        $count = substr_count($line, '@');

        // Several people on one line, as an email program copies them.
        if ($count > 1) {
            $parts = preg_split('/[;,\t]+(?=(?:[^"]*"[^"]*")*[^"]*$)|(?<=>)\s+|\s+(?=[^\s,;<>"]+@)(?![^<]*>)/u', $line);
            $people = [];
            $bad = false;
            foreach (array_filter(array_map('trim', $parts)) as $part) {
                $one = $this->readOne([$part]);
                $one ? $people[] = $one : $bad = $bad || str_contains($part, '@');
            }

            return $bad ? [] : $people;
        }

        if ($count === 0) {
            return [];
        }

        $delimiter = str_contains($line, "\t") ? "\t" : (str_contains($line, ';') ? ';' : ',');
        $one = $this->readOne(array_map(fn ($c) => trim((string) $c), str_getcsv($line, $delimiter, '"', '')));

        return $one ? [$one] : [];
    }

    /** @param list<string> $cells */
    private function readOne(array $cells): ?array
    {
        $email = $name = $centre = null;
        $centres = config('gmu.centres');
        foreach ($cells as $cell) {
            if ($email === null && str_contains($cell, '@')) {
                // "Name <address>", "Name address" or the address alone.
                if (! preg_match('/^(.*?)[<(\[]?\s*(?:mailto:)?([^\s<>()\[\],;:"]+@[^\s<>()\[\],;:"]+?)\.?\s*[>)\]]?$/u', $cell, $m)
                    || ! filter_var($email = mb_strtolower($m[2]), FILTER_VALIDATE_EMAIL)) {
                    return null;
                }
                $before = trim($m[1], " \t\"'<([-:,");
                $name = $before !== '' ? $before : $name;
            } elseif (preg_match('/\p{L}{2,}/u', $cell)) {
                $known = collect($centres)->first(fn ($c) => mb_strtolower($c) === mb_strtolower($cell));
                if ($known) {
                    $centre = $known;
                } elseif ($name === null) {
                    $name = $cell;
                } else {
                    $centre ??= $cell;
                }
            }
        }

        return $email === null ? null : [
            'email'  => $email,
            'name'   => $name === null ? null : mb_substr(preg_replace('/\s+/u', ' ', $name), 0, 255),
            'centre' => $centre === null ? null : mb_substr($centre, 0, 255),
        ];
    }

    /**
     * Add these people, and put them all on the list if one is given. Someone already in the book
     * keeps what it knows, except for a name or centre given now; a portal account's own details win.
     *
     * @param  array<string, array{email:string,name:?string,centre:?string}>  $people
     * @return array{added:int, known:int, stopped:int, ids:list<int>}
     */
    public function add(array $people, ?int $listId, ?User $by): array
    {
        $this->sync();

        return DB::transaction(function () use ($people, $listId, $by) {
            $added = $stopped = 0;
            $ids = [];
            // In batches: a list can hold thousands.
            foreach (array_chunk($people, 500) as $chunk) {
                $emails = array_column($chunk, 'email');
                $known = EmailContact::whereIn('email', $emails)->get()->keyBy('email');
                $new = [];
                foreach ($chunk as $person) {
                    if ($contact = $known[$person['email']] ?? null) {
                        $contact->fill(array_filter(['name' => $person['name'], 'centre' => $person['centre']]))->save();
                        $stopped += (int) ($contact->opted_out_at !== null);
                    } else {
                        $new[] = $person + ['added_by' => $by?->id, 'created_at' => now(), 'updated_at' => now()];
                    }
                }
                EmailContact::insert($new);
                $added += count($new);
                $these = EmailContact::whereIn('email', $emails)->pluck('id')->all();
                if ($listId) {
                    DB::table('email_contact_email_list')->insertOrIgnore(array_map(fn ($id) => ['email_contact_id' => $id, 'email_list_id' => $listId], $these));
                }
                array_push($ids, ...$these);
            }

            return ['added' => $added, 'known' => count($ids) - $added, 'stopped' => $stopped, 'ids' => $ids];
        });
    }

    /** An audience with every key there and nothing unexpected in it. */
    public static function audience(?array $a): array
    {
        $ints = fn ($v) => array_values(array_unique(array_map('intval', array_filter((array) $v, 'is_numeric'))));

        return [
            'everyone' => (bool) ($a['everyone'] ?? false),
            'lists'    => $ints($a['lists'] ?? []),
            'roles'    => array_values(array_filter((array) ($a['roles'] ?? []), 'is_string')),
            'people'   => $ints($a['people'] ?? []),
            'calls'    => CallGroups::clean($a['calls'] ?? []),
        ];
    }

    /** Everyone an audience names, each once, whether or not GMU may email them. */
    public function named(array $audience): Builder
    {
        $a = self::audience($audience);

        return EmailContact::query()->current()
            ->where(function ($q) use ($a) {
                $q->whereRaw('1 = 0');
                if ($a['everyone']) {
                    $q->orWhereRaw('1 = 1');
                }
                if ($a['people']) {
                    $q->orWhereIn('email_contacts.id', $a['people']);
                }
                if ($a['lists']) {
                    $q->orWhereHas('lists', fn ($l) => $l->whereIn('email_lists.id', $a['lists']));
                }
                if ($roles = array_diff($a['roles'], ['reviewer'])) {
                    $q->orWhereHas('user', fn ($u) => $u->holding(array_values($roles)));
                }
                if (in_array('reviewer', $a['roles'], true)) {
                    $q->orWhereHas('user', fn ($u) => $u->where('is_reviewer', true));
                }
                $this->groups->orWhereIn($q, $a['calls']);
            });
    }

    /** Those of them who will get it. */
    public function recipients(array $audience): Builder
    {
        return $this->named($audience)->whereNull('opted_out_at');
    }

    /** An audience in words, a line for each choice, so whoever sends it reads who it is for. */
    public function describe(array $audience): array
    {
        $a = self::audience($audience);
        if ($a['everyone']) {
            return ['Everyone in the address book'];
        }
        $n = count($a['people']);
        $roles = Role::pluck('display_name', 'name');

        return [
            ...$this->groups->describe($a['calls']),
            ...EmailList::whereIn('id', $a['lists'])->orderBy('name')->pluck('name')->map(fn ($name) => 'The list "' . $name . '"'),
            ...array_map(fn ($r) => 'Everyone with the role ' . ($r === 'reviewer' ? 'Reviewer' : RoleLook::label($r, $roles[$r] ?? $r)), $a['roles']),
            ...($n ? [$n . ' ' . Str::plural('person', $n) . ' chosen by name'] : []),
        ];
    }

    /** Roles to write to, each with how many people: [key, label, count]. */
    public function roles(): Collection
    {
        return Role::all()->sortBy(fn (Role $r) => RoleLook::order($r->name))
            ->map(fn (Role $r) => [$r->name, RoleLook::label($r->name, $r->display_name)])
            ->push(['reviewer', 'Reviewer'])
            ->map(fn ($r) => [...$r, $this->recipients(['roles' => [$r[0]]])->count()])
            ->filter(fn ($r) => $r[2] > 0)->values();
    }
}
