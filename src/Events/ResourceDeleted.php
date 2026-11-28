<?php

declare(strict_types=1);

namespace Crom\Events;

use Illuminate\Database\Eloquent\Model;

final class ResourceDeleted
{
    public function __construct(
        public readonly string $handle,
        public readonly Model $model,
    ) {}
}
