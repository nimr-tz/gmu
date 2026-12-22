<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailContact;
use App\Models\EmailList;
use App\Models\EmailMessage;
use App\Services\Email\AddressBook;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The email manager's address book: the people GMU can write to, in and out of the portal, and its lists. */
class EmailContactsController extends Controller
{
    public function __construct(private AddressBook $book) {}

    public function index(Request $request)
    {
        $this->book->sync();

        $show = in_array($request->query('show'), ['not-in', 'in', 'stopped'], true) ? $request->query('show') : null;
        $list = $request->query('list') ? EmailList::find((int) $request->query('list')) : null;
        $term = trim((string) $request->query('search'));

        return view('admin.emails.people', [
            'people' => EmailContact::current()->with(['user', 'lists'])
                ->when($show === 'not-in', fn ($q) => $q->notSignedIn())
                ->when($show === 'in', fn ($q) => $q->hasSignedIn())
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
                'not-in'  => EmailContact::current()->notSignedIn()->count(),
                'in'      => EmailContact::current()->hasSignedIn()->count(),
                'stopped' => EmailContact::current()->whereNotNull('opted_out_at')->count(),
            ],
        ]);
    }

    public function create(Request $request)
    {
        return view('admin.emails.add', ['lists' => EmailList::orderBy('name')->get(), 'picked' => (int) $request->query('list')]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'people'   => ['nullable', 'string', 'max:500000', 'required_without:file'],
            'file'     => ['nullable', 'file', 'max:2048', 'extensions:csv,txt,tsv'],
            'list'     => ['nullable', 'integer', 'exists:email_lists,id'],
            'new_list' => ['nullable', 'string', 'max:80'],
        ], [
            'people.required_without' => 'Paste at least one email address, or choose a file.',
            'file.extensions' => 'Choose a CSV or text file. From Excel, copy the cells and paste them instead, or save the sheet as CSV.',
        ]);

        $text = ($data['people'] ?? '') . "\n" . ($request->file('file')?->get() ?? '');
        $parsed = $this->book->parse($text);
        if (! $parsed['people']) {
            throw ValidationException::withMessages(['people' => 'No email address could be read. Put each person on a line of their own, with their email address.']);
        }

        $list = filled($data['new_list'] ?? null)
            ? EmailList::firstOrCreate(['name' => trim($data['new_list'])])
            : (isset($data['list']) ? EmailList::find($data['list']) : null);
        $done = $this->book->add($parsed['people'], $list?->id, $request->user());

        $said = $done['added'] . ' ' . Str::plural('person', $done['added']) . ' added'
            . ($done['known'] ? ', ' . $done['known'] . ' already here' : '')
            . ($list ? '. All of them are on "' . $list->name . '"' : '') . '.';

        // The lines that could not be read go back in the box, to be put right.
        if ($n = count($parsed['unread'])) {
            return redirect()->route('admin.emails.people.create', array_filter(['list' => $list?->id]))
                ->withInput(['people' => implode("\n", $parsed['unread']), 'list' => $list?->id])
                ->with('success', $said)
                ->with('error', $n . ' ' . Str::plural('line', $n) . ' had no email address we could read. ' . ($n === 1 ? 'It is' : 'They are') . ' in the box below to put right.');
        }

        return redirect()->route('admin.emails.people', array_filter(['list' => $list?->id]))->with('success', $said);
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

    public function destroyList(EmailList $list)
    {
        $list->delete();

        return redirect()->route('admin.emails.people')->with('success', 'The list "' . $list->name . '" is deleted. Its people are still in the address book.');
    }
}
