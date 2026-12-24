{{--
    Which part of the portal a row belongs to, as the owner's dashboards mark it:
    "Internal grant" in brand blue, "Donor funding" in violet.
      part   seed | donor
--}}
@props(['part' => 'seed'])
<span {{ $attributes->merge(['class' => 'inline-flex h-5 items-center whitespace-nowrap rounded-md px-[7px] text-xs font-semibold ' . ($part === 'donor' ? 'bg-violet-100 text-violet-700' : 'bg-blue-100 text-blue-700')]) }}>{{ $part === 'donor' ? 'Donor funding' : 'Internal grant' }}</span>
