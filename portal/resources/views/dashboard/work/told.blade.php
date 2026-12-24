{{-- Calls colleagues saw and told GMU about, each answered here. Expects $pile. --}}
@php $calls = App\Models\FundingCall::where('status', 'open')->latest('id')->get(['id', 'title']); @endphp
<div class="flex flex-1 flex-col gap-4 bg-muted p-5">@foreach($pile['rows'] as $row)@include('donor.office.jobs.tip', ['tip' => $row['model']])@endforeach</div>
