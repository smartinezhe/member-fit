<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Payment;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Genera el PDF del reporte de ingresos: listado más totales por plan y por
 * método (RF-25, RN-09, DP-11).
 *
 * Recibe la consulta ya filtrada del listado (plan, método). Solo cuentan los
 * pagos de membresías no anuladas (RN-09), y filas y resumen usan el mismo rango.
 * Un extremo del rango vacío lo deja abierto de ese lado. Rechaza reportes de más
 * filas que memberfit.report_pdf_max_rows.
 *
 * No acota por usuario: los reportes son solo del administrador (RF-25).
 */
class GenerateIncomePdf
{
    public function __construct(
        private readonly GetIncomeSummary $summary,
        private readonly RenderReportPdf $renderer,
    ) {}

    /**
     * @param  Builder<Payment>  $payments
     *
     * @throws ValidationException
     */
    public function handle(Builder $payments, ?CarbonInterface $from, ?CarbonInterface $until, string $generatedBy): string
    {
        return $this->renderer->handle('reports.income', $this->data($payments, $from, $until, $generatedBy));
    }

    /**
     * Datos de la vista del reporte.
     *
     * @param  Builder<Payment>  $payments
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function data(Builder $payments, ?CarbonInterface $from, ?CarbonInterface $until, string $generatedBy): array
    {
        // reorder(): el orden del listado no sirve para contar; se ordena después.
        $inRange = clone $payments;
        $inRange->reorder()->paidBetween($from, $until);

        $rowsQuery = clone $inRange;
        $rowsQuery->countedAsIncome();

        $this->renderer->assertWithinRowLimit((clone $rowsQuery)->count());

        $rows = $rowsQuery
            ->with(['membership.member', 'membership.plan'])
            ->orderBy('paid_at')
            ->get();

        return [
            'title' => 'Reporte de ingresos',
            'period' => $this->renderer->periodLabel($from, $until),
            'generatedAt' => now(),
            'generatedBy' => $generatedBy,
            // El resumen aplica por su cuenta la regla de RN-09.
            'summary' => $this->summary->handle($inRange),
            'payments' => $rows,
        ];
    }
}
