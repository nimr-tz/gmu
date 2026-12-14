{{--
    A form that opens inside a card, under its head, to add a row to what the card lists.
    The wrapper holds the state, x-data="{ adding: false }", and a button in the card's
    actions opens it. After a failed save the page reopens the same panel: name it, and
    set adding from old('_form') === name.
      name       which panel this is ("spend", "visit")
      action     where it posts
      submit     the button's words ("Add expenditure")
      multipart  true when it carries a file
--}}
@props(['name', 'action', 'submit', 'multipart' => false])
<form x-cloak x-show="adding" method="POST" action="{{ $action }}" @if($multipart) enctype="multipart/form-data" @endif
      {{ $attributes->merge(['class' => 'border-b border-border bg-muted p-4']) }}>
    @csrf
    <input type="hidden" name="_form" value="{{ $name }}">
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">{{ $slot }}</div>
    <div class="mt-3.5 flex justify-end gap-2">
        <x-button x-on:click="adding = false">Cancel</x-button>
        <x-button type="submit" variant="primary">{{ $submit }}</x-button>
    </div>
</form>
