<?php

namespace App\Services\AI;

use App\Models\Award;
use App\Models\FundingCall;
use App\Models\Report;
use App\Models\User;

class GmuAiService
{
    public function __construct(
        private readonly GrantMatchingEngine  $matcher,
        private readonly ComplianceRiskEngine $riskEngine,
    ) {}

    // ── Grant Matching ───────────────────────────────────────────────────────

    public function matchResearchersToCall(FundingCall $call): array
    {
        return $this->matcher->topMatches($call);
    }

    // ── Compliance Risk Analysis ─────────────────────────────────────────────

    public function analyseAwardRisk(Award $award): array
    {
        $flags       = $this->riskEngine->analyse($award);
        $overallRisk = $this->riskEngine->overallRisk($flags);

        return [
            'flags'        => $flags,
            'overall_risk' => $overallRisk,
        ];
    }

    // ── Report Quality Check ─────────────────────────────────────────────────

    public function checkReportQuality(Report $report, string $reportText): array
    {
        $issues = [];

        if (strlen($reportText) < 300) {
            $issues[] = ['level' => 'high', 'message' => 'Report is very short (under 300 characters). Most funders expect detailed narrative.'];
        }

        if (!preg_match('/\d/', $reportText)) {
            $issues[] = ['level' => 'medium', 'message' => 'No numbers detected. Progress reports should include quantitative data.'];
        }

        $requiredKeywords = ['objective', 'result', 'challenge', 'next'];
        $missing = [];
        foreach ($requiredKeywords as $kw) {
            if (!str_contains(strtolower($reportText), $kw)) {
                $missing[] = $kw;
            }
        }
        if ($missing) {
            $issues[] = ['level' => 'low', 'message' => 'Consider covering: ' . implode(', ', $missing) . '.'];
        }

        return [
            'rule_issues' => $issues,
        ];
    }
}
