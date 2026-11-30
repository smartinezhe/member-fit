<?php

declare(strict_types=1);

namespace App\Filament\Resources\Attendances;

use App\Filament\Resources\Attendances\Pages\ListAttendances;
use App\Filament\Resources\Attendances\Tables\AttendancesTable;
use App\Models\Attendance;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Table;

/**
 * Listado de asistencias (RF-19, RF-23, RF-24).
 *
 * Es de solo lectura salvo eliminar, y eso solo lo hace el administrador para
 * corregir un registro por error: las asistencias nacen únicamente en la Action
 * RegisterCheckIn. El entrenador ve solo las de sus socios (Attendance::visibleTo).
 * La autorización está en AttendancePolicy.
 */
class AttendanceResource extends Resource
{
    protected static ?string $model = Attendance::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $modelLabel = 'asistencia';

    protected static ?string $pluralModelLabel = 'asistencias';

    protected static ?string $navigationLabel = 'Asistencias';

    public static function table(Table $table): Table
    {
        return AttendancesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAttendances::route('/'),
        ];
    }
}
