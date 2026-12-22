<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailContact;
use App\Models\EmailList;
use App\Models\EmailMessage;
use App\Services\Email\AddressBook;
use App\Services\Email\ListReader;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The email manager's address book: everyone GMU can write to, its lists, and bringing a list in. */
class EmailContactsController extends Controller
{
    public function __construct(private AddressBook $book) {}

    public function index(Request $request)
    {
        $this->book->sync();

        $show = in_array($request->query('show'), ['portal', 'stopped'], true) ? $request->query('show') : null;
        $list = $request->query('list') ? EmailList::find((int) $request->query('list')) : null;
        $term = trim((string) $request->query('search'));

        return view('admin.emails.people', [
            'people' => EmailContact::current()->with(['user', 'lists'])
                ->when($show === 'portal', fn ($q) => $q->whereNotNull('user_id'))
                ->when($show === 'stopped', fn ($q) => $q->whereNotNull('opted_out_at'))
                ->when($list, fn ($q) => $q->whereHas('lists', fn ($l) => $l->whereKey($list->id)))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('email', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%")->orWhere('centre', 'like', "%{$term}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$term}%")->orWhere('research_center', 'like', "%{$term}%"))))
                ->orderByRaw('case when name is null then 1 else 0 end')->orderBy('name')->orderBy('email')
                ->paginate(50)->withQueryString(),
            'show'   => $show,
            'list'   => $list,
            'term'   => $term,
            'lists'  => EmailList::withCount(['contacts' => fn ($q) => $q->current()])->orderBy('name')->get(),
            'counts' => [
                'all'     => EmailContact::current()->count(),
                'portal'  => EmailContact::current()->whereNotNull('user_id')->count(),
                'stopped' => EmailContact::current()->whereNotNull('opted_out_at')->count(),
            ],
        ]);
    }

    /** Bring in a list: read it, check it, save it. ?email= is the draft it was wanted for. */
    public function create(Request $request)
    {
        return view('admin.emails.add', [
            'lists'  => EmailList::orderBy('name')->get(),
            'picked' => (int) $request->query('list'),
            'draft'  => EmailMessage::where('status', EmailMessage::DRAFT)->find((int) $request->query('email')),
        ]);
    }

    /** Reads a file or pasted text into rows and columns for the person to check. Nothing is saved. */
    public function read(Request $request, ListReader $reader)
    {
        $data = $request->validate([
            'text' => ['nullable', 'string', 'max:5000000', 'required_without:file'],
            'file' => ['nullable', 'file', 'max:10240'],
        ], ['text.required_without' => 'Paste a list, or choose a file.', 'file.max' => 'This file is over 10 MB. Split it into smaller ones.', 'file.uploaded' => 'The file did not arrive. Try again, or choose a smaller one.']);

        try {
            return response()->json($request->hasFile('file')
                ? $reader->file($request->file('file')->getClientOriginalName(), $request->file('file')->get())
                : $reader->text($data['text']), options: JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
    }

    /** Saves the checked rows. They come as one piece of JSON: PHP drops form fields past the first thousand. */
    public function store(Request $request, ListReader $reader)
    {
        $data = $request->validate([
            'rows'     => ['required', 'json', 'max:15000000'],
            'columns'  => ['required', 'array', 'max:' . ListReader::MAX_COLUMNS],
            'list'     => ['nullable', 'integer', 'exists:email_lists,id'],
            'new_list' => ['nullable', 'string', 'max:80'],
            'email'    => ['nullable', 'integer'],
            'do'       => ['nullable', Rule::in(['save', 'write'])],
        ]);
        $rows = json_decode($data['rows'], true);
        if (! is_array($rows) || count($rows) > ListReader::MAX_ROWS) {
            throw ValidationException::withMessages(['rows' => 'This list is too long. Bring in at most ' . number_format(ListReader::MAX_ROWS) . ' people at a time.']);
        }
        if (! in_array('email', $data['columns'], true)) {
            throw ValidationException::withMessages(['rows' => 'Say which column holds the email addresses.']);
        }
        $read = $reader->people($rows, array_values($data['columns']));
        if (! $read['people']) {
            throw ValidationException::withMessages(['rows' => 'None of these rows has an email address we can read.']);
        }

        $list = filled($data['new_list'] ?? null)
            ? EmailList::firstOrCreate(['name' => trim($data['new_list'])])
            : (isset($data['list']) ? EmailList::find($data['list']) : null);
        $done = $this->book->add($read['people'], $list?->id, $request->user());

        $n = count($read['people']);
        $said = number_format($n) . ' ' . Str::plural('person', $n) . ($list ? ' saved on "' . $list->name . '"' : ' saved in the address book') . '.'
            . ($done['known'] ? ' ' . number_format($done['known']) . ' of them ' . ($done['known'] === 1 ? 'was' : 'were') . ' in the address book already.' : '')
            . ($read['bad'] ? ' ' . number_format($read['bad']) . ' ' . Str::plural('row', $read['bad']) . ' left out: no email address.' : '')
            . ($done['stopped'] ? ' ' . number_format($done['stopped']) . ' asked us to stop and will not be emailed.' : '');

        // Back to the email it was for, or on to a new one, already addressed to these people.
        $draft = EmailMessage::where('status', EmailMessage::DRAFT)->find((int) ($data['email'] ?? 0));
        if ($draft || ($data['do'] ?? null) === 'write') {
            $draft ??= new EmailMessage(['reply_to' => $request->user()->email, 'created_by' => $request->user()->id]);
            $list ??= $this->listFor($done['ids']);
            $was = AddressBook::audience($draft->audience);
            $draft->audience = AddressBook::audience(['lists' => [...$was['lists'], $list->id]] + $was);
            $draft->save();
            $to = route('admin.emails.show', $draft);
        } else {
            $to = route('admin.emails.people', array_filter(['list' => $list?->id]));
        }
        $request->session()->flash('success', $said);

        return response()->json(['to' => $to]);
    }

    /** Correct someone GMU added. A portal account's own details are kept under People and roles. */
    public function update(Request $request, EmailContact $contact)
    {
        abort_if($contact->user_id !== null, 409, 'This person has a portal account.');
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $contact->update($request->validate([
            'name'   => ['nullable', 'string', 'max:255'],
            'email'  => ['required', 'email', 'max:255', Rule::unique('email_contacts')->ignore($contact)],
            'centre' => ['nullable', 'string', 'max:255'],
        ], ['email.unique' => 'Someone else in the address book has that email address.']));

        return back()->with('success', 'Saved.');
    }

    /** What to do with the ticked people. */
    public function act(Request $request)
    {
        $data = $request->validate([
            'people'   => ['required', 'array'],
            'people.*' => ['integer'],
            'do'       => ['required', Rule::in(['write', 'list', 'unlist', 'delete'])],
            'list'     => ['required_if:do,list,unlist', 'nullable', 'integer', 'exists:email_lists,id'],
        ], ['people.required' => 'Tick at least one person first.', 'list.required_if' => 'Choose a list.']);

        $contacts = EmailContact::current()->whereIn('id', $data['people'])->get();
        $n = $contacts->count();
        $people = $n . ' ' . Str::plural('person', $n);

        if ($data['do'] === 'write') {
            $draft = EmailMessage::create([
                'audience' => AddressBook::audience(['people' => $contacts->modelKeys()]),
                'reply_to' => $request->user()->email, 'created_by' => $request->user()->id,
            ]);

            return redirect()->route('admin.emails.show', $draft);
        }

        if ($data['do'] === 'delete') {
            // Portal accounts live under People and roles. Someone who asked not to be emailed stays,
            // or adding their address again would start the emails again.
            $gone = $contacts->whereNull('user_id')->whereNull('opted_out_at');
            EmailContact::whereIn('id', $gone->modelKeys())->delete();
            $kept = $n - $gone->count();

            return back()->with('success', $gone->count() . ' removed from the address book.' . ($kept ? ' ' . $kept . ' stayed: they have a portal account, or asked not to be emailed.' : ''));
        }

        $list = EmailList::findOrFail($data['list']);
        $data['do'] === 'list' ? $list->contacts()->syncWithoutDetaching($contacts->modelKeys()) : $list->contacts()->detach($contacts->modelKeys());

        return back()->with('success', $people . ($data['do'] === 'list' ? ' added to "' : ' taken off "') . $list->name . '".');
    }

    public function renameList(Request $request, EmailList $list)
    {
        $list->update($request->validate(['name' => ['required', 'string', 'max:80', Rule::unique('email_lists')->ignore($list)]], ['name.unique' => 'Another list already has that name.']));

        return back()->with('success', 'The list is now called "' . $list->name . '".');
    }

    /** Deletes a list, and with it, when asked, the people who are only on that list. */
    public function destroyList(Request $request, EmailList $list)
    {
        $gone = 0;
        if ($request->boolean('people')) {
            // Accounts stay, and so does anyone who asked us to stop: we must remember not to write to them.
            $gone = EmailContact::whereNull('user_id')->whereNull('opted_out_at')
                ->whereHas('lists', fn ($l) => $l->whereKey($list->id))
                ->whereDoesntHave('lists', fn ($l) => $l->whereKeyNot($list->id))->delete();
        }
        $list->delete();

        return redirect()->route('admin.emails.people')->with('success', 'The list "' . $list->name . '" is deleted'
            . ($request->boolean('people') ? ', with ' . number_format($gone) . ' ' . Str::plural('person', $gone) . ' who ' . ($gone === 1 ? 'was' : 'were') . ' on no other list.' : '. Its people are still in the address book.'));
    }

    /** A list for people brought in without one, so an email can be addressed to them all. */
    private function listFor(array $ids): EmailList
    {
        $name = $base = 'List of ' . now()->format('j M Y H:i');
        for ($i = 2; EmailList::where('name', $name)->exists(); $i++) {
            $name = "{$base} ({$i})";
        }
        $list = EmailList::create(['name' => $name]);
        foreach (array_chunk($ids, 500) as $some) {
            $list->contacts()->attach($some);
        }

        return $list;
    }
}
