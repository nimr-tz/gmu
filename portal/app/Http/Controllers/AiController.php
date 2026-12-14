<?php

namespace App\Http\Controllers;

use App\Models\Award;
use App\Models\FundingCall;
use App\Models\Report;
use App\Services\AI\GmuAiService;
use Illuminate\Http\Request;

class AiController extends Controller
{
    public function __construct(private readonly GmuAiService $ai) {}

    // ── Grant Matching ───────────────────────────────────────────────────────

    public function matchingIndex()
    {
        return view('ai.matching', ['calls' => $this->openCalls(), 'call' => null, 'matches' => [], 'llmActive' => $this->ai->llmAvailable()]);
    }

    public function matchCall(FundingCall $call)
    {
        $call->load('donor:id,name,acronym');

        return view('ai.matching', [
            'calls'      => $this->openCalls(),
            'call'       => $call,
            'matches'    => $this->ai->matchResearchersToCall($call),
            'interested' => $call->interests()->pluck('user_id')->all(),
            'llmActive'  => $this->ai->llmAvailable(),
        ]);
    }

    private function openCalls()
    {
        return FundingCall::with('donor:id,name,acronym')->where('status', 'open')->orderBy('deadline')->get();
    }

    // ── Risk Analysis ────────────────────────────────────────────────────────

    public function riskIndex()
    {
        return view('ai.risk', ['awards' => $this->activeAwards(), 'award' => null, 'result' => null, 'llmActive' => $this->ai->llmAvailable()]);
    }

    public function riskAnalysis(Award $award)
    {
        $award->load('donor:id,name,acronym');

        return view('ai.risk', [
            'awards' => $this->activeAwards(),
            'award'  => $award,
            'result' => $this->ai->analyseAwardRisk($award),
            'llmActive' => $this->ai->llmAvailable(),
        ]);
    }

    private function activeAwards()
    {
        return Award::with('donor:id,name,acronym')->where('status', 'active')->orderBy('end_date')->get();
    }

    // ── Report Quality ───────────────────────────────────────────────────────

    public function reportQuality(Request $request, Report $report)
    {
        $this->authorize('view', $report);

        $reportText = $request->validate(['text' => 'required|string|min:50|max:20000'])['text'];
        $result     = $this->ai->checkReportQuality($report, $reportText);
        return response()->json($result);
    }

    // ── Proposal Section Drafting ────────────────────────────────────────────

    public function draftSection(Request $request)
    {
        abort_unless($this->ai->llmAvailable(), 503, 'AI provider not configured.');

        $data = $request->validate([
            'section'  => 'required|in:abstract,background,objectives,methodology,impact',
            'context'  => 'required|string|min:30|max:2000',
        ]);

        $draft = $this->ai->draftProposalSection($data['section'], $data['context']);
        return response()->json(['draft' => $draft]);
    }

    // ── AI Assistant Hub ─────────────────────────────────────────────────────

    public function hub()
    {
        return view('ai.hub', [
            'llmActive' => $this->ai->llmAvailable(),
            'openCalls' => FundingCall::where('status', 'open')->count(),
            'awards'    => Award::where('status', 'active')->count(),
        ]);
    }
}
