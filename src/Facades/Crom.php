<?php

declare(strict_types=1);

namespace Crom\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * Static access to the Crom manager.
 *
 * @see \Crom\Crom
 */
class Crom extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Crom\Crom::class;
    }
}
