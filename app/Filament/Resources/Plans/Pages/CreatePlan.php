<?php

declare(strict_types=1);

namespace App\Filament\Resources\Plans\Pages;

use App\Filament\Resources\Plans\PlanResource;
use Filament\Resources\Pages\CreateRecord;

/**
 * Página de creación de planes (RF-08).
 *
 * Solo ajusta la interfaz: el botón «Crear y crear otro» se oculta y, tras
 * crear el plan, se vuelve al listado en lugar de abrir la edición.
 */
class CreatePlan extends CreateRecord
{
    protected static string $resource = PlanResource::class;

    // Oculta el botón «Crear y crear otro»; quedan solo «Crear» y «Cancelar».
    protected static bool $canCreateAnother = false;

    // Tras crear, redirige al listado (tabla) del recurso.
    protected function getRedirectUrl(): string
    {
        return $this->getResourceUrl();
    }
}
