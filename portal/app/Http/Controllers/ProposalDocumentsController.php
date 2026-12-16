<?php

namespace App\Http\Controllers;

use App\Models\Proposal;
use App\Models\ProposalDocument;
use App\Support\GrantFiles;
use App\Support\UploadRules;
use Illuminate\Http\Request;

/**
 * Concept notes, full proposals, budgets, letters of support and ethics
 * paperwork — the artefacts of the pre-award process (audit finding M7).
 *
 * The table, model and relationship existed and the proposal page eagerly
 * loaded documents it never displayed; there was no route, controller or
 * interface, so nothing could be attached to a proposal at all.
 */
class ProposalDocumentsController extends Controller
{
    public const TYPES = [
        'concept_note'       => 'Concept note',
        'letter_of_intent'   => 'Letter of intent',
        'full_proposal'      => 'Full proposal',
        'budget'             => 'Budget',
        'budget_narrative'   => 'Budget narrative',
        'letter_of_support'  => 'Letter of support',
        'ethics'             => 'Ethics / protocol',
        'cv'                 => 'CV / biosketch',
        'commitment_letter'  => 'Letter of commitment',
        'donor_form'         => 'Donor form',
        'other'              => 'Other',
    ];

    public function store(Request $request, Proposal $proposal)
    {
        $this->authorize('manageDocuments', $proposal);

        $data = $request->validate([
            'title'         => 'required|string|max:255',
            'document_type' => 'required|in:' . implode(',', array_keys(self::TYPES)),
            'file'          => UploadRules::repositoryRequired(),
            'change_note'   => 'nullable|string|max:2000',
            // An outside member's paper (their CV, letter of commitment or budget part), uploaded by the team.
            'proposal_team_member_id' => ['nullable', \Illuminate\Validation\Rule::exists('proposal_team_members', 'id')->where('proposal_id', $proposal->id)->whereNull('user_id')],
        ]);
        $memberId = $data['proposal_team_member_id'] ?? null;

        // Once the DG approves, the versions are final: only the signed letter of support can
        // still be added, until it goes to the PI (the owner, 16 Dec 2026).
        if ($proposal->isFrozen() && ($proposal->sent_to_pi_at || $data['document_type'] !== 'letter_of_support')) {
            return back()->withInput()->with('error', $proposal->sent_to_pi_at
                ? 'It has gone to the PI, so its documents are final.'
                : 'The Director General approved these versions, so they are final. Only the signed letter of support can be added.');
        }

        $file = $request->file('file');

        // Version within this proposal and document type, so revisions of the
        // same artefact read as v1, v2, v3 rather than all looking current.
        $version = $proposal->documents()
            ->where('document_type', $data['document_type'])
            ->where('proposal_team_member_id', $memberId)
            ->max('version') + 1;

        // Every new version says what changed, so reviewers read the difference.
        if ($version > 1 && blank($data['change_note'] ?? null)) {
            return back()->withInput()->withErrors(['change_note' => 'Say what changed since version ' . ($version - 1) . '.']);
        }

        $document = $proposal->documents()->create([
            'proposal_team_member_id' => $memberId,
            'uploaded_by'   => auth()->id(),
            'document_type' => $data['document_type'],
            'title'         => $data['title'],
            'file_path'     => GrantFiles::store($file, 'proposal-documents'),
            'file_name'     => $file->getClientOriginalName(),
            'file_size'     => $file->getSize(),
            'version'       => min($version, 127),
            'change_note'   => $version > 1 ? $data['change_note'] : null,
        ]);

        app(\App\Services\DonorProposals::class)->versionUploaded($proposal->load('leadPi'), $document, auth()->user());

        return back()->with('success', 'Version ' . $version . ' uploaded. The rest of the team can see it.');
    }

    public function download(Proposal $proposal, ProposalDocument $document)
    {
        $this->authorize('view', $proposal);

        return GrantFiles::download($document->file_path, $document->file_name);
    }

    public function destroy(Proposal $proposal, ProposalDocument $document)
    {
        abort_unless($document->proposal_id === $proposal->id, 404);
        $this->authorize('manageDocuments', $proposal);

        // A version that went to review is part of the record and is never deleted.
        if ($document->wentToReview()) {
            return back()->with('error', 'Version ' . $document->version . ' went to review in round ' . $document->review_round . ', so it stays for the record. Upload a new version instead.');
        }
        $this->authorize('deleteDocument', [$proposal, $document]);

        GrantFiles::delete($document->file_path);
        $document->delete();

        return back()->with('success', 'Draft version deleted.');
    }
}
