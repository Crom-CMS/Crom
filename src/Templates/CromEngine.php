<?php

declare(strict_types=1);

namespace Crom\Templates;

use Illuminate\Contracts\View\Engine;

/**
 * Laravel view engine for `*.crom.html` files.
 */
class CromEngine implements Engine
{
    public function __construct(private readonly Runtime $runtime) {}

    public function get($path, array $data = []): string
    {
        return $this->runtime->renderFile($path, new Context($data));
    }
}
