<?php

namespace App\Http\Controllers\DonorFunding;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SeedGrant\ReviewsController as InternalReviews;
use App\Models\DonorReview;
use App\Services\DonorFunding\Applying;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;

/** A donor reviewer's own comments. Behind the same one-time reviewer declaration as every review. */
class ReviewsController extends Controller implements HasMiddleware
{
    public function __construct(private Applying $applying) {}

    public static function middleware(): array { return InternalReviews::middleware(); }

    private function mine(Request $request, DonorReview $review): DonorReview
    {
        abort_unless($review->reviewer_id === $request->user()->id && $review->left_at === null, 403);

        return $review->load(['application.lead', 'application.files', 'comments']);
    }

    public function index(Request $request)
    {
        $all = DonorReview::with(['application.lead', 'comments'])->where('reviewer_id', $request->user()->id)->whereNull('left_at')->orderBy('due_on')->get();
        [$open, $done] = $all->partition(fn (DonorReview $r) => $r->isOpen());

        return view('donor.reviews.index', ['open' => $open->values(), 'done' => $done->whereNotNull('sent_at')->sortByDesc('sent_at')->values()]);
    }

    public function show(Request $request, DonorReview $review)
    {
        return view('donor.reviews.show', ['review' => $this->mine($request, $review), 'a' => $review->application]);
    }

    /** Saved as they write, or sent with "Send all my comments to GMU". */
    public function save(Request $request, DonorReview $review)
    {
        $this->mine($request, $review);
        $texts = $request->validate(['comments' => ['array', 'max:60'], 'comments.*' => ['nullable', 'string', 'max:3000']])['comments'] ?? [];
        try {
            $this->applying->saveComments($review, $texts);
            if (! $request->boolean('send')) {
                return response()->json(['saved' => now()->format('H:i')]);
            }
            $this->applying->sendComments($review);
        } catch (\DomainException $e) {
            return $request->expectsJson() ? response()->json(['message' => $e->getMessage()], 409) : back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('donor.reviews.show', $review)->with('success', 'Your comments are with GMU. Thank you.');
    }

    public function cannot(Request $request, DonorReview $review)
    {
        $this->mine($request, $review);
        abort_unless($review->isOpen(), 404);
        $why = $request->validate(['why' => ['required', 'string', 'max:500']], ['why.*' => 'Say why in a few words, so GMU can find someone else.'])['why'];
        $this->applying->cannotReview($review, $why);

        return redirect()->route('donor.reviews.index')->with('success', 'Thank you for telling us. GMU will ask someone else.');
    }
}
