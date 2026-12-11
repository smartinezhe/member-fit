<?php

declare(strict_types=1);

namespace App\Filament\Resources\Attendances\Tables;

use App\Actions\GenerateAttendancePdf;
use App\Enums\Role;
use App\Filament\Actions\PdfExportAction;
use App\Filament\Exports\AttendanceExporter;
use App\Filament\Filters\DateRangeFilter;
use App\Models\Attendance;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\ExportAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Tabla de asistencias (RF-19, RF-23, RF-24).
 *
 * Solo configura la interfaz. La acotación por rol la hace Attendance::visibleTo(),
 * el rango de fechas Attendance::attendedBetween() y la búsqueda Member::matchingSearch();
 * los tres viven en los modelos y los reutilizarán los reportes. Abre con el mes
 * actual (RF-24). Las asistencias de socios eliminados lógicamente siguen
 * apareciendo con su nombre. Eliminar (RF-19) lo permite solo AttendancePolicy,
 * al administrador.
 */
class AttendancesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query): Builder {
                $query->with(['member.trainer', 'checkedInBy']);

                $user = Auth::user();

                // Sin un usuario válido no se muestra ningún registro.
                return $user instanceof User
                    ? $query->visibleTo($user)
                    : $query->whereRaw('1 = 0');
            })
            ->columns([
                TextColumn::make('attended_on')
                    ->label('Fecha')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('checked_in_at')
                    ->label('Hora')
                    ->dateTime('H:i')
                    ->sortable(),
                // Busca por nombre, apellido, documento o teléfono del socio, incluso eliminado.
                TextColumn::make('member.full_name')
                    ->label('Socio')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                        'member',
                        fn (Builder $member) => $member->withTrashed()->matchingSearch($search),
                    )),
                TextColumn::make('member.document_number')
                    ->label('Documento'),
                TextColumn::make('member.trainer.name')
                    ->label('Entrenador')
                    ->placeholder('Sin asignar'),
                TextColumn::make('checkedInBy.name')
                    ->label('Registrado por'),
            ])
            ->filters([
                // Abre con el mes actual (RF-24); un extremo vacío deja el rango abierto.
                DateRangeFilter::make(
                    'attended_between',
                    'Fecha de asistencia',
                    fn (Builder $query, ?Carbon $from, ?Carbon $until): Builder => $query->attendedBetween($from, $until),
                ),
                // El entrenador solo ve sus socios, así que el filtro no le sirve.
                SelectFilter::make('trainer')
                    ->label('Entrenador')
                    ->options(fn (): array => User::query()
                        ->where('role', Role::Trainer)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('member', fn (Builder $member) => $member->withTrashed()->where('trainer_id', $data['value']))
                        : $query)
                    ->visible(function (): bool {
                        $user = Auth::user();

                        return $user instanceof User && $user->hasRole(Role::Admin, Role::Receptionist);
                    }),
            ])
            // Exporta el listado tal como se ve, con sus filtros (RF-24, DP-11). Solo el administrador.
            ->headerActions([
                ExportAction::make()
                    ->exporter(AttendanceExporter::class)
                    ->label('Exportar a Excel')
                    ->icon(Heroicon::TableCells)
                    ->color('success')
                    ->extraAttributes(['class' => 'memberfit-export-excel'])
                    ->columnMapping(false)
                    ->authorize('export'),
                PdfExportAction::make(
                    filter: 'attended_between',
                    fileName: 'asistencias',
                    model: Attendance::class,
                    generate: fn (Builder $query, ?Carbon $from, ?Carbon $until, string $generatedBy): string => app(GenerateAttendancePdf::class)->handle($query, $from, $until, $generatedBy),
                ),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->modalHeading('Eliminar asistencia')
                    ->modalDescription('Úselo solo para corregir una asistencia registrada por error. Esta acción no se puede deshacer.')
                    ->successNotificationTitle('Asistencia eliminada'),
            ])
            ->defaultSort('checked_in_at', 'desc')
            ->defaultPaginationPageOption(25);
    }
}
