<?php

declare(strict_types=1);

namespace App\Filament\Resources\Members\Pages;

use App\Filament\Resources\Members\MemberResource;
use Filament\Resources\Pages\CreateRecord;

/**
 * Creación de socios (RF-09). Solo ajusta la interfaz: se oculta
 * «Crear y crear otro» y, tras crear, se vuelve al listado. La
 * normalización del teléfono vive en el modelo Member (RN-11).
 */
class CreateMember extends CreateRecord
{
    protected static string $resource = MemberResource::class;

    // Oculta el botón «Crear y crear otro»; quedan solo «Crear» y «Cancelar».
    protected static bool $canCreateAnother = false;

    // Tras crear, redirige al listado (tabla) del recurso.
    protected function getRedirectUrl(): string
    {
        return $this->getResourceUrl();
    }
}
