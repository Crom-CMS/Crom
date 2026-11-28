<div class="crom-form">
    @if ($success)
        <div class="mb-6 rounded-md border border-green-200 bg-green-50 px-4 py-3 text-green-800" role="status">{{ $success_message }}</div>
    @endif

    @if ($has_errors)
        <div class="mb-6 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            {{ __('Please correct the highlighted fields.') }}
        </div>
    @endif

    {{ $view->open(array_merge(['class' => 'space-y-5'], $attributes)) }}
        @foreach ($fields as $field)
            {{ $field['html'] }}
        @endforeach
        <button type="submit" class="rounded-md bg-indigo-600 px-5 py-2.5 font-semibold text-white shadow-sm hover:bg-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
            {{ $submit_label }}
        </button>
    {{ $view->close() }}
</div>
