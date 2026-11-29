<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Payment;

/**
 * Ingresos por mes de los últimos N meses, el actual incluido (RF-22, RN-09).
 *
 * Suma los pagos de membresías no anuladas agrupados por el mes de paid_at (en
 * America/Bogota, que es la zona en la que se guardan las fechas). Devuelve una
 * entrada por mes, del más antiguo al más reciente, con cero en los meses sin
 * pagos.
 */
class GetIncomeByMonth
{
    /**
     * @return array<string, float> Mes (Y-m) => total en COP.
     */
    public function handle(int $months = 6): array
    {
        $firstMonth = today()->startOfMonth()->subMonths($months - 1);

        $totals = Payment::query()
            ->countedAsIncome()
            ->paidBetween($firstMonth, today()->endOfMonth())
            ->toBase()
            ->selectRaw("DATE_FORMAT(paid_at, '%Y-%m') as month, SUM(amount) as total")
            ->groupBy('month')
            ->pluck('total', 'month');

        $series = [];

        for ($offset = 0; $offset < $months; $offset++) {
            $month = $firstMonth->copy()->addMonths($offset)->format('Y-m');
            $series[$month] = (float) ($totals[$month] ?? 0);
        }

        return $series;
    }
}
