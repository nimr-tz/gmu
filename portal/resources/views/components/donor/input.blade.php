{{-- A labelled field at the size of these pages. type "area" for longer text. --}}
@props(['name', 'label', 'value' => null, 'help' => null, 'type' => 'text', 'id' => null, 'bag' => 'default', 'rows' => 3])
@php $id ??= $name; @endphp
<div class="min-w-0">
    <label for="{{ $id }}" class="mb-1.5 block text-[14px] font-semibold">{{ $label }}</label>
    @if($type === 'area')<textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" {{ $attributes->merge(['class' => 'textarea text-[15px]']) }}>{{ old($name, $value) }}</textarea>
    @else<input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" value="{{ old($name, $value) }}" {{ $attributes->merge(['class' => 'input h-[46px] text-[15px]']) }}>@endif
    @if($help)<p class="mt-1.5 text-[13px] text-muted-foreground">{{ $help }}</p>@endif
    @if($errors->{$bag}->has($name))<span class="error-text">{{ $errors->{$bag}->first($name) }}</span>@endif
</div>
