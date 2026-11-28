<input id="{{ $id }}" type="{{ $fieldtype->timeEnabled() ? 'datetime-local' : 'date' }}" wire:model="{{ $model }}"
       @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
       @if ($hasError) aria-invalid="true" @endif
       @class(['input', 'input-error' => $hasError])>
