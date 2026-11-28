<div id="{{ $id }}" class="rounded-md bg-zinc-50/80 p-4 ring-1 ring-zinc-200"
     @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
    <div class="grid grid-cols-12 gap-x-4 gap-y-4">
        @foreach ($fieldtype->fields() as $nested)
            @include('crom::cp.partials.field', [
                'field' => $nested,
                'model' => $model.'.'.$nested->handle(),
                'sidebar' => true,
                'nested' => true,
                'errors' => $errors,
                'values' => $values ?? [],
            ])
        @endforeach
    </div>
    @if ($fieldtype->fields()->isEmpty())
        <p class="text-sm text-zinc-500">{{ __('Add nested fields in the blueprint (fields YAML).') }}</p>
    @endif
</div>
