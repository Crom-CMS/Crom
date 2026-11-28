<?php

declare(strict_types=1);

namespace Crom\Events;

use Crom\Content\User;

/**
 * Dispatched after a user has been deleted.
 */
class UserDeleted
{
    public function __construct(public readonly User $user) {}
}
