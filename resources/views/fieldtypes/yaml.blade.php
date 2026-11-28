<textarea id="{{ $id }}" wire:model="{{ $model }}" rows="{{ max(6, (int) $fieldtype->config('rows', 12)) }}"
          spellcheck="false" placeholder="key: value"
          @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
          @if ($hasError) aria-invalid="true" @endif
          @class(['input font-mono text-sm leading-relaxed', 'input-error' => $hasError])></textarea>
