<?php

declare(strict_types=1);

namespace App\Filament\Exports;

use App\Models\Attendance;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Builder;

/**
 * Exporta a Excel el listado de asistencias (RF-24).
 *
 * Las columnas son las del listado. La consulta es la de la tabla, con sus
 * filtros activos (rango de fechas, entrenador y búsqueda, DP-11). Los textos
 * libres neutralizan valores que empiezan por =, +, - o @ (RNF-11).
 */
class AttendanceExporter extends ReportExporter
{
    protected static ?string $model = Attendance::class;

    protected static function reportName(): string
    {
        return 'asistencias';
    }

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('attended_on')
                ->label('Fecha')
                ->state(fn (Attendance $record): string => $record->attended_on->format('d/m/Y')),
            ExportColumn::make('checked_in_at')
                ->label('Hora')
                ->state(fn (Attendance $record): string => $record->checked_in_at->format('H:i')),
            ExportColumn::make('member_name')
                ->label('Socio')
                ->state(fn (Attendance $record): string => $record->member->full_name)
                ->preventFormulaInjection(),
            ExportColumn::make('member_document')
                ->label('Documento')
                ->state(fn (Attendance $record): string => "{$record->member->document_type->value} {$record->member->document_number}")
                ->preventFormulaInjection(),
            ExportColumn::make('trainer_name')
                ->label('Entrenador')
                ->state(fn (Attendance $record): string => $record->member->trainer?->name ?? 'Sin asignar')
                ->preventFormulaInjection(),
            ExportColumn::make('checked_in_by_name')
                ->label('Registrado por')
                ->state(fn (Attendance $record): string => $record->checkedInBy->name)
                ->preventFormulaInjection(),
        ];
    }

    /**
     * Carga las relaciones que usan las columnas, para no consultar fila por fila.
     */
    public static function modifyQuery(Builder $query): Builder
    {
        return $query->with(['member.trainer', 'checkedInBy']);
    }

    public function getFileName(Export $export): string
    {
        return 'asistencias-'.now()->format('Y-m-d').'-'.$export->getKey();
    }
}
