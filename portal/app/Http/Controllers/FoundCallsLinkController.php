<?php

namespace App\Http\Controllers;

use App\Models\FinderRun;
use App\Models\FoundCall;
use App\Models\FundingCall;
use App\Services\CallFinder;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;

/**
 * The private link the daily search uses instead of a person uploading its file (the owner, 22 Dec
 * 2026). It has its own key (GMU_FINDER_KEY) and no sign-in. The key does two things only: read
 * which calls the portal already has, so the search skips them, and hand over new ones. What it
 * hands over goes through the same checks as an upload and waits for GMU.
 */
class FoundCallsLinkController extends Controller implements HasMiddleware
{
    /** A shorter key could be guessed, so the link stays shut. */
    private const KEY_LENGTH = 32;

    public static function middleware(): array
    {
        return [function (Request $request, Closure $next) {
            $key = (string) config('gmu.finder_key');
            abort_if(strlen($key) < self::KEY_LENGTH, 404);
            abort_unless(hash_equals($key, (string) $request->bearerToken()), 401);

            return $next($request);
        }];
    }

    /** What the search should not bring again, and how its last list was taken. */
    public function known(): JsonResponse
    {
        $brief = fn ($call) => ['title' => $call->title, 'link' => (string) $call->link, 'deadline' => $call->deadline?->toDateString()];
        $last = FinderRun::latest('id')->first();

        return response()->json([
            'known' => FundingCall::whereDate('deadline', '>=', today())->get()->toBase()->map($brief)
                ->concat(FoundCall::whereDate('deadline', '>=', today())->get()->toBase()->map($brief))
                ->unique(fn ($call) => mb_strtolower($call['title']) . $call['link'])->values(),
            'left_out' => FinderRun::where('started_at', '>=', now()->subDays(60))->get()->toBase()
                ->flatMap(fn (FinderRun $run) => $run->filtered ?? [])->unique(fn ($call) => $call['title'] . $call['link'])->values(),
            'last' => $last ? ['number' => $last->id, 'status' => $last->status, 'received' => $last->found, 'new' => $last->kept, 'left_out' => $last->filtered ?? []] : null,
        ]);
    }

    /** The day's new calls. An empty list is a search that found nothing new: it is recorded, and nobody is told. */
    public function receive(Request $request): JsonResponse
    {
        abort_if(strlen($request->getContent()) > 2 * 1024 * 1024, 413);
        $calls = $request->json('calls') === [] ? [] : CallFinder::read($request->getContent());
        if ($calls === null || count($calls) > CallFinder::MOST) {
            return response()->json(['message' => 'Send {"calls": [...]} with at most ' . CallFinder::MOST . ' calls.'], 422);
        }

        $busy = FinderRun::underWay()->exists();
        $run = FinderRun::create(['started_at' => now(), 'filtered' => []]
            + ($calls ? ['status' => 'waiting', 'calls' => $calls] : ['status' => 'done', 'finished_at' => now()]));
        if ($calls && ! $busy) { // otherwise the scheduler takes it up next
            CallFinder::checkAfterResponse($run);
        }

        return response()->json(['number' => $run->id, 'received' => count($calls)], 202);
    }
}
