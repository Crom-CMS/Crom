<label for="{{ $id }}" class="inline-flex cursor-pointer items-center gap-3">
    <input id="{{ $id }}" type="checkbox" wire:model="{{ $model }}" class="peer sr-only"
           @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
    <span class="toggle" aria-hidden="true"></span>
    <span class="label">{{ $field->display() }}</span>
</label>
