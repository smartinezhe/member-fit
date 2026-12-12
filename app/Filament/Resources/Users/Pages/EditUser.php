<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\EditRecord;

/**
 * Edición de usuarios (RF-06). Tras guardar, se vuelve al listado.
 */
class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    // Tras guardar los cambios, redirige al listado (tabla) del recurso.
    protected function getRedirectUrl(): ?string
    {
        return $this->getResourceUrl();
    }
}
