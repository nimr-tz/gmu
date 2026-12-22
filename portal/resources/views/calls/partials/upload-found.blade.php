{{-- "Upload found calls": picks the file the weekly search left and sends it; waits while the portal checks one. Expects $checkingNow; $class restyles the button for the band. --}}
@php $class ??= null; $words = $checkingNow ? 'Checking found calls' : 'Upload found calls'; @endphp
<form method="POST" action="{{ route('found-calls.upload') }}" enctype="multipart/form-data" x-data="{ sending: false }">
    @csrf
    <input type="file" name="file" accept=".json,application/json" class="hidden" x-ref="file" aria-label="File of found calls" x-on:change="if ($event.target.files.length) { sending = true; $el.form.submit() }">
    @if($class)<button type="button" @disabled($checkingNow) x-bind:disabled="sending || @js($checkingNow)" x-on:click="$refs.file.click()" class="{{ $class }} disabled:opacity-60"><x-icon name="upload" class="size-4" />{{ $words }}</button>
    @else<x-button icon="upload" :disabled="$checkingNow" x-bind:disabled="sending || {{ $checkingNow ? 'true' : 'false' }}" x-on:click="$refs.file.click()">{{ $words }}</x-button>@endif
</form>
