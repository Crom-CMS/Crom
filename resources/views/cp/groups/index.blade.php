<x-crom::layout :title="__('Groups')">
    <div x-data="{ creating: {{ $errors->any() ? 'true' : 'false' }} }">
        <x-crom::page-header :title="__('Groups')" :subtitle="__('Permission sets you assign to control panel users.')">
            <x-slot:actions>
                <a href="{{ route('crom.groups.create') }}" class="btn btn-primary"><x-crom::icon name="plus" class="h-4 w-4" /> {{ __('New group') }}</a>
            </x-slot:actions>
        </x-crom::page-header>

        <div class="card overflow-hidden">
            @if ($groups->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-zinc-500">{{ __('No groups yet. Create one to give editors limited access.') }}</p>
            @else
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Title') }}</th>
                            <th scope="col">{{ __('Handle') }}</th>
                            <th scope="col">{{ __('Permissions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($groups as $group)
                            <tr>
                                <td><a href="{{ route('crom.groups.edit', $group->handle()) }}" class="font-medium hover:text-accent-700">{{ $group->title() }}</a></td>
                                <td class="font-mono text-xs text-zinc-500">{{ $group->handle() }}</td>
                                <td class="text-zinc-600">{{ count($group->permissions()) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
</x-crom::layout>
