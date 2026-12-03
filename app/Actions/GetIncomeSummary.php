<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Support\IncomeSummary;
use Illuminate\Database\Eloquent\Builder;

/**
 * Calcula el resumen de ingresos de una consulta de pagos (RN-09, RF-25).
 *
 * Recibe la consulta ya filtrada del listado (rango de fechas, plan, método) para
 * que el resumen coincida con las filas del reporte (DP-11). Aplica por su cuenta
 * la regla de RN-09: solo cuentan los pagos de membresías no anuladas. El total
 * y el desglose por plan y por método se calculan en SQL.
 *
 * No acota por usuario: los reportes son solo del administrador (RF-25).
 */
class GetIncomeSummary
{
    /**
     * @param  Builder<Payment>  $payments
     */
    public function handle(Builder $payments): IncomeSummary
    {
        // reorder(): un ORDER BY no es válido en una consulta de agregación.
        $query = clone $payments;
        $query->reorder()->countedAsIncome();

        $byPlan = (clone $query)->toBase()
            ->join('memberships', 'memberships.id', '=', 'payments.membership_id')
            ->join('plans', 'plans.id', '=', 'memberships.plan_id')
            ->selectRaw('plans.name as label, SUM(payments.amount) as total')
            ->groupBy('plans.name')
            ->orderBy('plans.name')
            ->pluck('total', 'label')
            ->map(fn (mixed $total): float => (float) $total)
            ->all();

        $methodTotals = (clone $query)->toBase()
            ->selectRaw('payments.method as method, SUM(payments.amount) as total')
            ->groupBy('payments.method')
            ->pluck('total', 'method');

        // En el orden de los métodos del enum, solo los que tienen pagos.
        $byMethod = [];

        foreach (PaymentMethod::cases() as $method) {
            if ($methodTotals->has($method->value)) {
                $byMethod[(string) $method->getLabel()] = (float) $methodTotals[$method->value];
            }
        }

        return new IncomeSummary(
            total: (float) (clone $query)->sum('amount'),
            paymentsCount: (clone $query)->count(),
            byPlan: $byPlan,
            byMethod: $byMethod,
        );
    }
}
