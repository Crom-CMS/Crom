<input id="{{ $id }}" type="number" step="1" inputmode="numeric" wire:model="{{ $model }}"
       @if ($fieldtype->config('min') !== null) min="{{ (int) $fieldtype->config('min') }}" @endif
       @if ($fieldtype->config('max') !== null) max="{{ (int) $fieldtype->config('max') }}" @endif
       @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
       @if ($hasError) aria-invalid="true" @endif
       @class(['input max-w-xs', 'input-error' => $hasError])>
