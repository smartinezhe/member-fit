<?php

declare(strict_types=1);

namespace App\Filament\Actions;

use App\Filament\Filters\DateRangeFilter;
use App\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Acción «Exportar a PDF» de los listados de reportes (RF-24, RF-25, DP-11).
 *
 * El PDF es el listado filtrado más un resumen: parte de la consulta ya filtrada
 * de la tabla y del rango de fechas que tiene el filtro. Solo configura la
 * interfaz; el reporte lo arma la Action que se le pasa en $generate.
 *
 * - Solo el administrador (habilidad export de la Policy del modelo). Se
 *   autoriza al mostrar el botón y otra vez al ejecutarlo: ocultar el botón no
 *   impide la llamada.
 * - Los errores del reporte (falta una fecha, rango invertido, más filas que el
 *   máximo de PDF) se muestran como notificación y no se descarga nada.
 * - La descarga usa streamDownload: Livewire solo descarga respuestas de tipo
 *   StreamedResponse o BinaryFileResponse.
 * - Estilo del botón: rojo (danger) con ícono de documento, para distinguirlo del
 *   botón verde de Excel. Se define aquí para que todos los listados lo compartan.
 */
class PdfExportAction
{
    /**
     * @param  string  $filter  Nombre del filtro de rango de fechas del listado.
     * @param  string  $fileName  Prefijo del archivo; se le añade la fecha de hoy.
     * @param  class-string  $model  Modelo cuya habilidad export se comprueba.
     * @param  Closure  $generate  fn (Builder $query, ?Carbon $from, ?Carbon $until, string $generatedBy): string
     */
    public static function make(string $filter, string $fileName, string $model, Closure $generate): Action
    {
        return Action::make('exportPdf')
            ->label('Exportar a PDF')
            ->icon(Heroicon::DocumentText)
            ->color('danger')
            ->authorize(fn (): bool => Gate::allows('export', $model))
            ->action(function (Component $livewire) use ($filter, $fileName, $model, $generate): ?StreamedResponse {
                Gate::authorize('export', $model);

                $user = Auth::user();

                abort_unless($user instanceof User && $livewire instanceof HasTable, 403);

                [$from, $until] = DateRangeFilter::rangeFromState($livewire->getTableFilterState($filter));

                try {
                    $pdf = $generate($livewire->getTableQueryForExport(), $from, $until, $user->name);
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->danger()
                        ->title('No se pudo generar el PDF')
                        ->body((string) collect($exception->errors())->flatten()->first())
                        ->send();

                    return null;
                }

                return response()->streamDownload(
                    function () use ($pdf): void {
                        echo $pdf;
                    },
                    $fileName.'-'.now()->format('Y-m-d').'.pdf',
                    ['Content-Type' => 'application/pdf'],
                );
            });
    }
}
