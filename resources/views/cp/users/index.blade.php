<x-crom::layout :title="__('Users')">
    <x-crom::page-header :title="__('Users')">
        <x-slot:actions>
            <a href="{{ route('crom.users.create') }}" class="btn btn-primary"><x-crom::icon name="plus" class="h-4 w-4" /> {{ __('Create user') }}</a>
        </x-slot:actions>
    </x-crom::page-header>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">{{ __('Name') }}</th>
                    <th scope="col">{{ __('Email') }}</th>
                    <th scope="col">{{ __('Role') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($users as $user)
                    <tr>
                        <td>
                            <span class="flex items-center gap-3">
                                <span class="grid h-8 w-8 place-items-center rounded-full bg-zinc-800 text-xs font-semibold text-white" aria-hidden="true">{{ $user->initials() }}</span>
                                <a href="{{ route('crom.users.edit', $user->id()) }}" class="font-medium hover:text-accent-700">{{ $user->name() }}</a>
                            </span>
                        </td>
                        <td class="text-zinc-600">{{ $user->email() }}</td>
                        <td><span class="badge badge-draft">{{ $user->isSuper() ? __('Super admin') : __('User') }}</span></td>
                        <td class="text-right">
                            @if ($user->id() !== auth('crom')->id())
                                <form method="POST" action="{{ route('crom.users.destroy', $user->id()) }}" x-data @submit="if (! confirm(@js(__('Delete this user?')))) $event.preventDefault()">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-ghost btn-sm text-red-600 hover:bg-red-50">{{ __('Delete') }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-crom::layout>
