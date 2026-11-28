<?php

declare(strict_types=1);

use Crom\Facades\Crom;

it('boots the package and merges config', function () {
    expect(config('crom.cp.route'))->toBe('crom')
        ->and(Crom::version())->toBeString();
});
