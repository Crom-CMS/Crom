<input id="{{ $id }}" type="time" wire:model="{{ $model }}"
       @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
       @if ($hasError) aria-invalid="true" @endif
       @class(['input max-w-[10rem]', 'input-error' => $hasError])>
