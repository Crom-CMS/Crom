<textarea id="{{ $id }}" wire:model="{{ $model }}" rows="{{ max(4, (int) $fieldtype->config('rows', 8)) }}"
          spellcheck="false" placeholder="{{ __('<p>HTML…</p>') }}"
          @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
          @if ($hasError) aria-invalid="true" @endif
          @class(['input font-mono text-sm', 'input-error' => $hasError])></textarea>
