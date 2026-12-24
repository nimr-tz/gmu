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
        return view('ai.matching', ['calls' => $this->openCalls(), 'call' => null, 'matches' => []]);
    }

    public function matchCall(FundingCall $call)
    {
        $call->load('donor:id,name,acronym');

        return view('ai.matching', [
            'calls'      => $this->openCalls(),
            'call'       => $call,
            'matches'    => $this->ai->matchResearchersToCall($call),
            'interested' => $call->interests()->pluck('user_id')->all(),
        ]);
    }

    private function openCalls()
    {
        return FundingCall::with('donor:id,name,acronym')->where('status', 'open')->orderBy('deadline')->get();
    }

    // ── Risk Analysis ────────────────────────────────────────────────────────

    public function riskIndex()
    {
        return view('ai.risk', ['awards' => $this->activeAwards(), 'award' => null, 'result' => null]);
    }

    public function riskAnalysis(Award $award)
    {
        $award->load('donor:id,name,acronym');

        return view('ai.risk', [
            'awards' => $this->activeAwards(),
            'award'  => $award,
            'result' => $this->ai->analyseAwardRisk($award),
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

    // ── AI Assistant Hub ─────────────────────────────────────────────────────

    public function hub()
    {
        return view('ai.hub', [
            'openCalls' => FundingCall::where('status', 'open')->count(),
            'awards'    => Award::where('status', 'active')->count(),
        ]);
    }
}
