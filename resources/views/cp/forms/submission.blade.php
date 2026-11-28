@php
    $known = $form->fields();
    $extra = array_diff_key($submission->data(), $known->keyBy(fn ($field) => explode('.', $field->handle())[0])->all());
@endphp
<x-crom::layout :title="__('Submission')">
    <x-crom::page-header :title="$submission->date()->format('Y-m-d H:i')" :back="['url' => route('crom.forms.show', $form->handle()), 'label' => $form->title()]"
                         :subtitle="__('Submission :id', ['id' => $submission->id()])">
        <x-slot:actions>
            <form method="POST" action="{{ route('crom.forms.submissions.destroy', [$form->handle(), $submission->id()]) }}"
                  x-data @submit="if (! confirm(@js(__('Delete this submission?')))) $event.preventDefault()">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-ghost text-red-600 hover:bg-red-50"><x-crom::icon name="trash" class="h-4 w-4" /> {{ __('Delete') }}</button>
            </form>
        </x-slot:actions>
    </x-crom::page-header>

    <dl class="card divide-y divide-zinc-100">
        @foreach ($known as $field)
            <div class="grid gap-1 px-5 py-4 sm:grid-cols-[12rem_1fr] sm:gap-4">
                <dt class="text-sm font-medium text-zinc-500">{{ $field->display() }}</dt>
                <dd class="whitespace-pre-line break-words text-zinc-900">{{ $submission->text($field->handle()) ?: '—' }}</dd>
            </div>
        @endforeach
        @foreach ($extra as $key => $value)
            <div class="grid gap-1 px-5 py-4 sm:grid-cols-[12rem_1fr] sm:gap-4">
                <dt class="font-mono text-sm text-zinc-400">{{ $key }}</dt>
                <dd class="whitespace-pre-line break-words text-zinc-900">{{ \Crom\Forms\Submission::stringify($value) ?: '—' }}</dd>
            </div>
        @endforeach
    </dl>
</x-crom::layout>
