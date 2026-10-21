<?php

use Illuminate\Support\Facades\Route;
use VanOns\FilamentPreview\Http\Controllers\PreviewController;

Route::middleware(config('filament-preview.route.middleware'))
    ->prefix(config('filament-preview.route.prefix'))
    ->group(function () {
        Route::get('{token}', PreviewController::class)
            ->where('token', '[A-Za-z0-9]+')
            ->name(config('filament-preview.route.name'));
    });
