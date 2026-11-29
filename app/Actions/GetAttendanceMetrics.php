<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Attendance;
use App\Support\AttendanceMetrics;
use Carbon\CarbonInterface;

/**
 * Calcula las métricas de asistencia de un rango de fechas (RN-10).
 *
 * - Total: asistencias con attended_on dentro del rango (extremos inclusivos).
 * - Socios únicos: socios distintos con alguna asistencia en el rango.
 * - Promedio diario: total ÷ días del rango. Si el rango incluye fechas
 *   futuras, los días se cuentan hasta hoy. Con cero días contados (rango
 *   futuro o invertido) el promedio es 0, sin dividir por cero.
 *
 * No acota por usuario: los reportes son solo del administrador (RF-24).
 */
class GetAttendanceMetrics
{
    public function handle(CarbonInterface $from, CarbonInterface $until): AttendanceMetrics
    {
        $from = $from->copy()->startOfDay();
        $until = $until->copy()->startOfDay();

        if ($from->greaterThan($until)) {
            return new AttendanceMetrics(0, 0, 0.0);
        }

        $query = Attendance::query()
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
