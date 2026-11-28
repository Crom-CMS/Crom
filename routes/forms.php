<?php

declare(strict_types=1);

use Crom\Http\FormController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'throttle:crom-forms'])
    ->post('!/crom/forms/{form}', FormController::class)
    ->where('form', '[A-Za-z0-9_-]+')
    ->name('crom.forms.submit');
