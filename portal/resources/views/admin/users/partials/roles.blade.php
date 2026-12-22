{{-- The roles to tick, by group. Inside partials/form, whose variables it uses. --}}
@php use App\Support\RoleLook as R; @endphp
<section class="{{ $card }} shadow-lift">
    <header class="{{ $head }}"><h2 class="{{ $h2 }}">Roles</h2><p class="mt-0.5 text-[13px] text-muted-foreground">Tick as many as they need</p></header>
    <div class="flex flex-col gap-5 p-5">
        @foreach($groups as $group => $names)
            <fieldset>
                <legend class="mb-2 text-[13px] font-medium text-gray-700">{{ $group }}</legend>
                <div class="grid gap-2.5 md:grid-cols-2">
                    @foreach($names as $name)
                        <label class="flex cursor-pointer items-center gap-3.5 rounded-[14px] border border-border px-4 py-3 transition-colors hover:border-gray-400 has-[:disabled]:cursor-not-allowed has-[:disabled]:border-dashed has-[:disabled]:bg-gray-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring {{ $on($name) }}">
                            <x-role-mark :role="$name" />
                            <span class="min-w-0 flex-1 leading-snug"><span class="block text-[14px] font-semibold">{{ $info[$name]['label'] }}</span><span class="block text-[12.5px] text-muted-foreground" x-text="clash('{{ $name }}') ? 'Not together with ' + info[clash('{{ $name }}')].label : @js(R::about($name))">{{ R::about($name) }}</span></span>
                            <input type="checkbox" name="roles[]" value="{{ $name }}" x-model="picked" :disabled="!! clash('{{ $name }}')" class="checkbox size-5 shrink-0 rounded-md {{ $tick($name) }}" @checked(in_array($name, $held, true))>
                        </label>
                    @endforeach
                    @if($group === 'Research')
                        <label class="flex cursor-pointer items-center gap-3.5 rounded-[14px] border border-border px-4 py-3 transition-colors hover:border-gray-400 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring {{ $on('reviewer') }}">
                            <x-role-mark role="reviewer" />
                            <span class="min-w-0 flex-1 leading-snug"><span class="block text-[14px] font-semibold">Reviewer</span><span class="block text-[12.5px] text-muted-foreground">{{ R::about('reviewer') }}</span></span>
                            <input type="hidden" name="is_reviewer" value="0">
                            <input type="checkbox" name="is_reviewer" value="1" x-model="reviewer" class="checkbox size-5 shrink-0 rounded-md {{ $tick('reviewer') }}" @checked($reviewer)>
                        </label>
                    @endif
                </div>
            </fieldset>
        @endforeach
        @error('roles')<p class="text-[13px] text-danger-ink">{{ $message }}</p>@enderror
        @error('roles.*')<p class="text-[13px] text-danger-ink">{{ $message }}</p>@enderror
    </div>
</section>
