<?php

namespace VanOns\FilamentPreview\Contracts;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders a (possibly unsaved) model the way the public site does. Usually the
 * front-end controller of the model, so the preview shows exactly what the
 * published page will look like.
 */
interface RendersPreview
{
    public function renderPreview(Model $record): Response|Responsable;
}
