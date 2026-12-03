<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Attendance;
use App\Support\AttendanceMetrics;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Calcula las métricas de asistencia de un rango de fechas (RN-10).
 *
 * - Total: asistencias con attended_on dentro del rango (extremos inclusivos).
 * - Socios únicos: socios distintos con alguna asistencia en el rango.
 * - Promedio diario: total ÷ días del rango. Si el rango incluye fechas
 *   futuras, los días se cuentan hasta hoy. Con cero días contados (rango
 *   futuro o invertido) el promedio es 0, sin dividir por cero.
 *
 * Con una consulta dada, las métricas cuentan solo esas asistencias (por
 * ejemplo las de un listado filtrado), para que el resumen de un reporte
 * coincida con su listado (DP-11).
 *
 * No acota por usuario: los reportes son solo del administrador (RF-24).
 */
class GetAttendanceMetrics
{
    /**
     * @param  Builder<Attendance>|null  $attendances  Consulta ya filtrada del listado; sin ella, todas las asistencias.
     */
    public function handle(CarbonInterface $from, CarbonInterface $until, ?Builder $attendances = null): AttendanceMetrics
    {
        $from = $from->copy()->startOfDay();
        $until = $until->copy()->startOfDay();

        if ($from->greaterThan($until)) {
            return new AttendanceMetrics(0, 0, 0.0);
        }

        // reorder(): un ORDER BY no es válido en una consulta de agregación.
        $query = clone ($attendances ?? Attendance::query());
        $query->reorder()
            ->whereBetween('attended_on', [$from->toDateString(), $until->toDateString()]);

        $total = (clone $query)->count();
        $uniqueMembers = (clone $query)->distinct()->count('member_id');

        // Días contados: hasta hoy si el rango llega al futuro (RN-10).
        $today = today();
        $lastCountedDay = $until->lessThan($today) ? $until : $today;
        $days = $from->greaterThan($lastCountedDay)
            ? 0
            : (int) $from->diffInDays($lastCountedDay) + 1;

        return new AttendanceMetrics(
            total: $total,
            uniqueMembers: $uniqueMembers,
            dailyAverage: $days > 0 ? $total / $days : 0.0,
        );
    }
}
