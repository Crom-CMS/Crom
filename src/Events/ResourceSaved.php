<?php

declare(strict_types=1);

namespace Crom\Events;

use Illuminate\Database\Eloquent\Model;

final class ResourceSaved
{
    public function __construct(
        public readonly string $handle,
        public readonly Model $model,
    ) {}
}
