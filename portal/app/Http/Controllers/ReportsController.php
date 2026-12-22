<?php

namespace App\Http\Controllers;

use App\Models\Report;
use App\Models\Award;
use App\Support\UploadRules;
use App\Support\GrantFiles;
use App\Services\Notifier;
use Illuminate\Http\Request;

class ReportsController extends Controller
{

    public function index(Request $request)
    {
        $this->authorize('viewAny', Report::class);

        $user = auth()->user();

        // Researchers see the reports for the awards they lead or work on; GMU sees them all.
        $visible = function () use ($user) {
            $query = Report::query();
            if (! $user->isGmuStaff()) {
                $query->whereHas('award.proposal', function ($q) use ($user) {
                    $q->where('lead_pi_id', $user->id)
                      ->orWhereHas('teamMembers', fn($t) => $t->where('user_id', $user->id));
                });
            }
            return $query;
        };

        $today = now()->toDateString();
        $views = [
            'overdue' => fn($q) => $q->whereNull('sent_to_donor_on')->where('status', 'pending')->whereDate('due_date', '<', $today),
            'due'     => fn($q) => $q->whereNull('sent_to_donor_on')->where('status', '!=', 'approved')
                                     ->whereDate('due_date', '>=', $today)->whereDate('due_date', '<=', now()->addDays(30)->toDateString()),
            'gmu'     => fn($q) => $q->whereNull('sent_to_donor_on')->whereIn('status', ['submitted', 'under_review']),
            'sent'    => fn($q) => $q->whereNotNull('sent_to_donor_on'),
        ];
        $counts = ['all' => $visible()->count()];
        foreach ($views as $key => $scope) {
            $counts[$key] = $scope($visible())->count();
        }

        $query = $visible()->with('award.donor', 'award.proposal.leadPi', 'submittedBy');

        if (isset($views[$request->view])) {
            $views[$request->view]($query);
        }

        if ($request->award_id) {
            $query->where('award_id', $request->award_id);
        }

        if ($request->status) {
            $query->where('status', $request->status);
        }

        if ($request->type) {
            $query->where('report_type', $request->type);
        }

        if ($request->search) {
            $term = "%{$request->search}%";
            $query->where(function ($q) use ($term) {
                $q->where('title', 'like', $term)
                  ->orWhereHas('award', fn($a) => $a->where('title', 'like', $term)->orWhere('contract_number', 'like', $term))
                  ->orWhereHas('award.donor', fn($d) => $d->where('name', 'like', $term)->orWhere('acronym', 'like', $term));
            });
        }

        // Staff see what they still owe first, the most late at the top; finished ones after.
        if (! $user->isGmuStaff()) {
            $query->orderByRaw("case when sent_to_donor_on is null and status <> 'approved' then 0 else 1 end");
        }
        $reports = $query->orderBy('due_date')->paginate(20)->withQueryString();

        return view('reports.index', compact('reports', 'counts'));
    }

    public function create(Request $request)
    {
        $this->authorize('create', Report::class);

        $awards = Award::with('donor')->where('status', 'active')->orderBy('title')->get();
        $selectedAward = $request->award_id ? Award::with('donor')->find($request->award_id) : null;

        return view('reports.create', compact('awards', 'selectedAward'));
    }

    public function store(Request $request)
    {
        $this->authorize('create', Report::class);

        $data = $request->validate([
            'award_id'    => 'required|exists:awards,id',
            'report_type' => 'required|in:technical,financial,combined',
            'title'       => 'required|string|max:255',
            'period_start'=> 'nullable|date',
            'period_end'  => 'nullable|date|after_or_equal:period_start',
            'due_date'    => 'required|date',
            'status'      => 'required|in:pending,submitted,under_review,approved,rejected',
            'file_path'   => UploadRules::office(UploadRules::MAX_LARGE),
            'gmu_comments'=> 'nullable|string',
        ]);

        $data['submitted_by'] = auth()->id();

        if ($request->hasFile('file_path')) {
            $data['file_path'] = GrantFiles::store($request->file('file_path'), 'reports');
            if (in_array($data['status'], ['submitted', 'under_review', 'approved'])) {
                $data['submitted_date'] = now()->toDateString();
            }
        }

        $report = Report::create($data);

        return redirect()->route('reports.show', $report)
            ->with('success', 'Report recorded successfully.');
    }

    public function show(Report $report)
    {
        $this->authorize('view', $report);

        $report->load('award.donor', 'award.proposal.leadPi', 'submittedBy', 'verifiedBy', 'sentBy');
        return view('reports.show', compact('report'));
    }

    public function edit(Report $report)
    {
        $this->authorize('update', $report);

        $awards = Award::with('donor')->where('status', 'active')->orderBy('title')->get();
        return view('reports.edit', compact('report', 'awards'));
    }

    public function update(Request $request, Report $report)
    {
        $this->authorize('update', $report);

        $data = $request->validate([
            'report_type' => 'required|in:technical,financial,combined',
            'title'       => 'required|string|max:255',
            'period_start'=> 'nullable|date',
            'period_end'  => 'nullable|date|after_or_equal:period_start',
            'due_date'    => 'required|date',
            'status'      => 'required|in:pending,submitted,under_review,approved,rejected',
            'file_path'   => UploadRules::office(UploadRules::MAX_LARGE),
            'gmu_comments'=> 'nullable|string',
            'sent_to_donor_on'      => 'nullable|date',
            'donor_acknowledgement' => 'nullable|string|max:255',
        ]);

        if ($request->hasFile('file_path')) {
            $data['file_path'] = GrantFiles::replace($request->file('file_path'), 'reports', $report->file_path);
        }

        // Forwarding a report to the donor is a separate act from approving it
        // internally, and the date is what the donor relationship turns on.
        if (! empty($data['sent_to_donor_on']) && ! $report->sent_to_donor_on) {
            $data['sent_by'] = auth()->id();
        }

        if (in_array($data['status'], ['submitted', 'under_review', 'approved']) && !$report->submitted_date) {
            $data['submitted_date'] = now()->toDateString();
        }

        // Approving a report is the institutional sign-off before it goes to the
        // donor. The submitter cannot sign off their own (finding H2).
        if ($data['status'] === 'approved' && $report->status !== 'approved') {
            $this->authorize('verify', $report);

            $data['verified_by'] = auth()->id();
            $data['verified_at'] = now();
        }

        $statusChanged = $report->status !== $data['status'];

        $report->update($data);

        if ($statusChanged && in_array($report->status, ['approved', 'rejected'], true)) {
            app(Notifier::class)->reportDecision($report->fresh(['submittedBy', 'award.proposal.leadPi']));
        }

        // Recorded from GMU's desk: back to the calendar, for the next one.
        if ($request->input('from') === 'desk') {
            return redirect()->route('dashboard', ['pile' => 'send'])->with('success', $report->title . ' is recorded as sent to the donor.');
        }

        return redirect()->route('reports.show', $report)
            ->with('success', 'Report updated successfully.');
    }

    /** The submitted report file — award team and GMU officers only. */
    public function download(Report $report)
    {
        $this->authorize('view', $report);

        return GrantFiles::download($report->file_path);
    }

    public function destroy(Report $report)
    {
        $this->authorize('delete', $report);

        $report->delete();
        return redirect()->route('reports.index')
            ->with('success', 'Report removed.');
    }
}
