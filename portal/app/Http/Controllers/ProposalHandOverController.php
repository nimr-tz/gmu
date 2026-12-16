<?php

namespace App\Http\Controllers;

use App\Http\Controllers\ProposalDocumentsController as Documents;
use App\Models\Proposal;
use App\Services\DonorProposals;
use App\Support\ZipPack;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * After the Director General approves (the owner, 16 Dec 2026): the planning officer
 * uploads the signed letter of support and sends the PI everything to apply with; the PI
 * downloads it in one go. Before that, the coordinator can take a proposal back from the
 * DRCP or the DG with their concerns.
 */
class ProposalHandOverController extends Controller
{
    public function __construct(private DonorProposals $flow) {}

    /** The planning officer (or the coordinator): "Send to the PI". */
    public function send(Proposal $proposal)
    {
        $this->authorize('prepare', $proposal);

        try {
            $this->flow->sendToPi($proposal, auth()->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Sent to ' . ($proposal->leadPi?->name ?? 'the PI') . '. They have the pack by email and in the portal. Pre-award ends here.');
    }

    /** The coordinator takes it back from the DRCP or the DG, with their concerns. */
    public function takeBack(Request $request, Proposal $proposal)
    {
        $this->authorize('coordinate', $proposal);

        $data = $request->validate(['concerns' => 'required|string|max:3000'],
            ['concerns.required' => 'Write their concerns, so you can forward them to the PI.']);

        try {
            $this->flow->takeBack($proposal, $data['concerns'], auth()->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->to(route('proposals.show', $proposal) . '#forward')
            ->with('success', 'Taken back. It is with GMU again: forward the concerns to the PI.');
    }

    /** The pack: the final version of each document and the letter of support, in one zip. */
    public function pack(Proposal $proposal)
    {
        $this->authorize('view', $proposal);
        abort_unless($proposal->isFrozen(), 404);

        $files = [];
        foreach ($proposal->load('documents.teamMember')->finalDocuments() as $doc) {
            $ext = pathinfo($doc->file_name ?: $doc->file_path, PATHINFO_EXTENSION);
            $name = collect([Documents::TYPES[$doc->document_type] ?? 'Document', $doc->teamMember?->name(), 'v' . $doc->version])->filter()->implode(' - ');
            $files[Str::of($name)->replaceMatches('/[\\\\\/:*?"<>|]+/', '')->toString() . ($ext ? '.' . $ext : '')] = $doc->file_path;
        }

        return response()->download(ZipPack::build($files), $proposal->reference() . ' pack.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }
}
