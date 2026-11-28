<?php

declare(strict_types=1);

namespace Crom\Support;

use InvalidArgumentException;

/**
 * Thrown when a user-supplied path or handle is unsafe.
 */
class InvalidPathException extends InvalidArgumentException {}
