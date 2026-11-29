<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Indicadores del panel para un usuario (RF-21).
 *
 * incomeThisMonth es null cuando el usuario no puede ver ingresos: solo el
 * administrador los ve (matriz de la sección 3).
 */
final readonly class DashboardIndicators
{
    public function __construct(
        public int $validMembers,
        public int $expiringSoonMembers,
        public int $attendancesToday,
        public ?float $incomeThisMonth,
    ) {}
}
