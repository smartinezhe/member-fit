<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Métricas de asistencia de un rango de fechas (RN-10).
 *
 * dailyAverage es el total dividido por los días contados del rango (hasta hoy
 * si el rango incluye fechas futuras); no está redondeado: el redondeo y el
 * formato son cosa de quien lo muestra.
 */
final readonly class AttendanceMetrics
{
    public function __construct(
        public int $total,
        public int $uniqueMembers,
        public float $dailyAverage,
    ) {}
}
