{{-- The email manager's two halves, in the band: the messages, and the address book. Expects $on ('messages' or 'people'). --}}
<nav class="mt-5 inline-flex max-w-full gap-0.5 overflow-x-auto rounded-[10px] bg-white/15 p-[3px]" aria-label="Email manager">
    @foreach([['messages', 'Emails', route('admin.emails.index')], ['people', 'Address book', route('admin.emails.people')]] as [$key, $label, $url])
        <a href="{{ $url }}" @if($on === $key) aria-current="page" @endif class="inline-flex h-8 items-center whitespace-nowrap rounded-[8px] px-3 text-[13px] font-medium focus-visible:ring-white {{ $on === $key ? 'bg-white text-office' : 'text-white hover:bg-white/10' }}">{{ $label }}</a>
    @endforeach
</nav>
