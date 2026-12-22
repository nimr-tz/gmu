{{--
    A second or later round: what this reviewer said last time, what GMU and the applicant said,
    and which sections changed. Expects $application, $stage, $form, $previousRound, $previousReview,
    $changed, $criteriaCount and $maxTotal (seed/review-show, seed/review-concept).
--}}
@php use App\Models\Seed\SeedReview; use App\Support\SeedGrant as S; @endphp
@if($previousRound)
    <section class="overflow-hidden rounded-[14px] border border-warn-line bg-warn-soft/50">
        <header class="flex items-center gap-2.5 border-b border-warn-line bg-warn-soft px-[18px] py-3"><x-icon name="history" class="size-4 text-warn-ink" /><h2 class="text-sm font-semibold text-amber-900">Since round {{ $previousRound->number }}</h2></header>
        <div class="grid gap-[18px] px-[18px] py-4 md:grid-cols-2 xl:grid-cols-4">
            @if($previousReview)
                <div><p class="text-[13px] text-muted-foreground">@if($previousReview->recommendation)You recommended <strong class="text-foreground">{{ SeedReview::RECOMMENDATIONS[$previousReview->recommendation] }}</strong>{{ $criteriaCount && $previousReview->total !== null ? ', scored it ' . S::trimNumber($previousReview->total) . ' of ' . S::trimNumber($maxTotal) : '' }} and wrote:@elseif($criteriaCount && $previousReview->total !== null)You gave it <strong class="text-foreground">{{ S::trimNumber($previousReview->total) }} of {{ S::trimNumber($maxTotal) }}</strong> and wrote:@else You wrote:@endif</p><p class="mt-1 whitespace-pre-line text-[13.5px] leading-relaxed text-gray-800">{{ $previousReview->comments }}</p></div>
            @endif
            @if($previousRound->decision_note)
                <div><p class="text-[13px] text-muted-foreground">GMU asked the applicant:</p><p class="mt-1 whitespace-pre-line text-[13.5px] leading-relaxed text-gray-800">{{ $previousRound->decision_note }}</p></div>
            @endif
            @if($previousRound->responded_at && $previousRound->response)
                <div><p class="text-[13px] font-semibold">The applicant’s response</p><p class="mt-1 whitespace-pre-line text-[13.5px] leading-relaxed text-gray-800">{{ $previousRound->response }}</p></div>
            @endif
            @if($changed !== null)
                @php $names = collect($form->sections($stage))->map(fn ($s) => $s[0])->put('title', 'Project title')->put('budget', $stage === 'concept' ? 'Estimated budget' : 'Detailed budget'); @endphp
                <div><p class="text-[13px] text-muted-foreground">What changed since round {{ $previousRound->number }}:</p>
                    @if($changed)
                        <ul class="mt-1.5 flex flex-col gap-1">
                            @foreach($changed as $key)
                                <li><a href="#{{ $key === 'title' || ($key === 'budget' && $stage === 'proposal') ? 'note-' . $key : $stage . '-' . $key }}" class="inline-flex items-center gap-1.5 text-[13.5px] font-medium text-gray-800 hover:underline"><span class="size-1.5 rounded-full bg-sky-500"></span>{{ $names[$key] ?? $key }}</a></li>
                            @endforeach
                        </ul>
                    @else
                        <p class="mt-1 text-[13.5px] text-gray-800">No section was changed. Read the applicant’s response.</p>
                    @endif
                </div>
            @endif
        </div>
    </section>
@endif
