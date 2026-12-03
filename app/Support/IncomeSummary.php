<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Resumen de ingresos de un listado de pagos (RN-09, RF-25).
 *
 * byPlan y byMethod mapean la etiqueta (nombre del plan, método de pago en
 * español) al total en COP. Solo incluyen los planes y métodos que tienen pagos.
 */
final readonly class IncomeSummary
{
    /**
     * @param  array<string, float>  $byPlan
     * @param  array<string, float>  $byMethod
     */
    public function __construct(
        public float $total,
        public int $paymentsCount,
        public array $byPlan,
        public array $byMethod,
    ) {}
}
