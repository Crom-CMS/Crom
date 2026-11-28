<?php

declare(strict_types=1);

it('exposes skip link, dialog aria, and translated labels on the CP shell', function () {
    useDriver('file');
    loginToCp();

    $html = $this->get(route('crom.dashboard'))->assertOk()->getContent();

    expect($html)->toContain('Skip to content')
        ->and($html)->toContain('role="dialog"')
        ->and($html)->toContain('aria-modal="true"')
        ->and($html)->toContain('for=')
        ->and($html)->not->toContain('TODO');
});
