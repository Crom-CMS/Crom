<input id="{{ $id }}" type="url" wire:model="{{ $model }}" placeholder="https://www.youtube.com/watch?v=…"
       @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
       @if ($hasError) aria-invalid="true" @endif
       @class(['input', 'input-error' => $hasError])>
