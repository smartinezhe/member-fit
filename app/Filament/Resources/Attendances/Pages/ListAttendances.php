<?php

declare(strict_types=1);

namespace App\Filament\Resources\Attendances\Pages;

use App\Filament\Resources\Attendances\AttendanceResource;
use Filament\Resources\Pages\ListRecords;

/**
 * Listado de asistencias. Sin acciones de cabecera: no se crean a mano.
 */
class ListAttendances extends ListRecords
{
    protected static string $resource = AttendanceResource::class;
}
