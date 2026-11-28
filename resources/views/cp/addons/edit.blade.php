<x-crom::layout :title="$title">
    <x-crom::page-header :title="$title" :subtitle="$addon['package'].' · v'.$addon['version']">
        <x-slot:actions>
            <a href="{{ route('crom.addons.index') }}" class="btn">{{ __('Back') }}</a>
        </x-slot:actions>
    </x-crom::page-header>

    @if ($fields === [])
        <div class="card p-5 text-sm text-zinc-600">{{ __('This add-on has no settings blueprint.') }}</div>
    @else
        <form method="POST" action="{{ route('crom.addons.update', $addon['handle']) }}" class="card max-w-xl space-y-5 p-5">
            @csrf
            @method('PUT')
            @foreach ($fields as $field)
                @if ($field['type'] === 'env')
                    <div>
                        <label class="label" for="{{ $field['handle'] }}_env">{{ $field['display'] }}</label>
                        <input id="{{ $field['handle'] }}_env" type="text" name="{{ $field['handle'] }}_env" class="input font-mono text-sm"
                               value="{{ old($field['handle'].'_env', $envStatus[$field['handle']]['env'] ?? $field['env'] ?? '') }}"
                               placeholder="ENV_VAR_NAME">
                        <p class="help mt-1">
                            {{ __('Reads from .env — never stored in content files.') }}
                            @if (($envStatus[$field['handle']]['set'] ?? false))
                                <span class="font-medium text-emerald-700 dark:text-emerald-300">{{ __('Set') }}</span>
                            @else
                                <span class="font-medium text-amber-700 dark:text-amber-300">{{ __('Not set') }}</span>
                            @endif
                        </p>
                        @if ($field['instructions'])
                            <p class="help">{{ $field['instructions'] }}</p>
                        @endif
                    </div>
                @elseif ($field['type'] === 'toggle')
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="{{ $field['handle'] }}" value="1" class="checkbox mt-0.5"
                               @checked(old($field['handle'], $values[$field['handle']] ?? false))>
                        <span>
                            <span class="font-medium">{{ $field['display'] }}</span>
                            @if ($field['instructions'])
                                <span class="mt-0.5 block text-xs text-zinc-500">{{ $field['instructions'] }}</span>
                            @endif
                        </span>
                    </label>
                @elseif ($field['type'] === 'textarea')
                    <div>
                        <label class="label" for="{{ $field['handle'] }}">{{ $field['display'] }}</label>
                        <textarea id="{{ $field['handle'] }}" name="{{ $field['handle'] }}" rows="4" class="input">{{ old($field['handle'], $values[$field['handle']] ?? '') }}</textarea>
                        @if ($field['instructions'])
                            <p class="help mt-1">{{ $field['instructions'] }}</p>
                        @endif
                    </div>
                @else
                    <div>
                        <label class="label" for="{{ $field['handle'] }}">{{ $field['display'] }}</label>
                        <input id="{{ $field['handle'] }}" type="text" name="{{ $field['handle'] }}" class="input"
                               value="{{ old($field['handle'], $values[$field['handle']] ?? '') }}">
                        @if ($field['instructions'])
                            <p class="help mt-1">{{ $field['instructions'] }}</p>
                        @endif
                    </div>
                @endif
            @endforeach
            <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
        </form>
    @endif
</x-crom::layout>
