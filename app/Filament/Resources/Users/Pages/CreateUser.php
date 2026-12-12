<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;

/**
 * Creación de usuarios (RF-06). Solo ajusta la interfaz: se oculta
 * «Crear y crear otro» y, tras crear, se vuelve al listado.
 */
class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    // Oculta el botón «Crear y crear otro»; quedan solo «Crear» y «Cancelar».
    protected static bool $canCreateAnother = false;

    // Tras crear, redirige al listado (tabla) del recurso.
    protected function getRedirectUrl(): string
    {
        return $this->getResourceUrl();
    }
}
