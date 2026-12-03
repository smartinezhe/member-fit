<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Attendance;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Genera el PDF del reporte de asistencia: listado más resumen de RN-10 (RF-24, DP-11).
 *
 * Recibe la consulta ya filtrada del listado. Las filas y las métricas usan el
 * mismo rango, así que el resumen coincide con lo que se lista. Exige las dos
 * fechas: el promedio diario de RN-10 se calcula sobre un rango de días.
 * Rechaza reportes de más filas que memberfit.report_pdf_max_rows.
 *
 * No acota por usuario: los reportes son solo del administrador (RF-24).
 */
class GenerateAttendancePdf
{
    public function __construct(
        private readonly GetAttendanceMetrics $metrics,
        private readonly RenderReportPdf $renderer,
    ) {}

    /**
     * @param  Builder<Attendance>  $attendances
     *
     * @throws ValidationException
     */
    public function handle(Builder $attendances, ?CarbonInterface $from, ?CarbonInterface $until, string $generatedBy): string
    {
        return $this->renderer->handle('reports.attendance', $this->data($attendances, $from, $until, $generatedBy));
    }

    /**
     * Datos de la vista del reporte.
     *
     * @param  Builder<Attendance>  $attendances
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function data(Builder $attendances, ?CarbonInterface $from, ?CarbonInterface $until, string $generatedBy): array
    {
        if ($from === null || $until === null) {
            throw ValidationException::withMessages([
                'range' => 'Indique el rango de fechas, desde y hasta, para generar el reporte de asistencia.',
            ]);
        }

        $from = $from->copy()->startOfDay();
        $until = $until->copy()->startOfDay();

        if ($from->greaterThan($until)) {
            throw ValidationException::withMessages([
                'range' => 'La fecha inicial no puede ser posterior a la final.',
            ]);
        }

        // reorder(): el orden del listado no sirve para contar; se ordena después.
        $query = clone $attendances;
        $query->reorder()->attendedBetween($from, $until);

        $this->renderer->assertWithinRowLimit((clone $query)->count());

        $rows = (clone $query)
            ->with(['member.trainer', 'checkedInBy'])
            ->orderBy('attended_on')
            ->orderBy('checked_in_at')
            ->get();

        return [
            'title' => 'Reporte de asistencia',
            'period' => $this->renderer->periodLabel($from, $until),
            'generatedAt' => now(),
            'generatedBy' => $generatedBy,
            'metrics' => $this->metrics->handle($from, $until, $attendances),
            'attendances' => $rows,
        ];
    }
}
