<?php

declare(strict_types=1);

namespace Crom\Templates\Tags;

use Crom\Contracts\FormRepository;
use Crom\Forms\FormView;
use Crom\Templates\TagCall;

/**
 * `{{ form:contact }}` renders the whole form with the default markup.
 *
 * As a pair, `{{ form:contact }} ... {{ /form:contact }}` wraps its body in the <form> tag
 * (with CSRF token and honeypot) and exposes: fields (each with handle, display, type,
 * instructions, required, value, options, error, id, name, input, html), errors, has_errors,
 * success, success_message, submit_label.
 * Params: in (instead of the method); any other param becomes an attribute of the <form> tag.
 */
class FormTag
{
    public function __construct(private readonly FormRepository $forms) {}

    public function __invoke(TagCall $tag): string
    {
        $handle = $tag->method() ?? $tag->string('in');

        if ($handle === '') {
            $tag->fail('{{ form }} needs a form, e.g. {{ form:contact }}');
        }

        $form = $this->forms->find($handle) ?? $tag->fail('Form "'.$handle.'" not found');
        $view = new FormView($form);
        $attributes = array_map(fn ($value) => is_scalar($value) ? (string) $value : '', array_diff_key($tag->params, ['in' => true]));

        if (! $tag->isPair()) {
            return $view->render($attributes)->toHtml();
        }

        return $view->open($attributes)->toHtml().$tag->parse($view->toArray()).$view->close()->toHtml();
    }
}
