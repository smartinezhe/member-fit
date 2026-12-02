<?php

declare(strict_types=1);

namespace App\Filament\Exports;

use App\Models\Payment;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Builder;

/**
 * Exporta a Excel el listado de pagos (RF-25).
 *
 * Las columnas son las del listado. La consulta es la de la tabla, con sus
 * filtros activos (rango de fechas, plan y método, DP-11). Solo incluye los
 * pagos de membresías no anuladas (RN-09): la regla se aplica aquí, y no solo
 * en la tabla, para que un pago anulado nunca salga en el archivo aunque la
 * consulta de la tabla cambie. Los textos libres neutralizan valores que
 * empiezan por =, +, - o @ (RNF-11).
 */
class PaymentExporter extends ReportExporter
{
    protected static ?string $model = Payment::class;

    protected static function reportName(): string
    {
        return 'pagos';
    }

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('paid_at')
                ->label('Fecha de pago')
                ->state(fn (Payment $record): string => $record->paid_at->format('d/m/Y H:i')),
            ExportColumn::make('member_name')
                ->label('Socio')
                ->state(fn (Payment $record): string => $record->membership->member->full_name)
                ->preventFormulaInjection(),
            ExportColumn::make('plan_name')
                ->label('Plan')
                ->state(fn (Payment $record): string => $record->membership->plan->name)
                ->preventFormulaInjection(),
            ExportColumn::make('method')
                ->label('Método de pago')
                ->state(fn (Payment $record): string => (string) $record->method->getLabel()),
            // Valor tal cual (por ejemplo 80000.00), en COP, para poder sumarlo en Excel.
            ExportColumn::make('amount')
                ->label('Valor (COP)')
                ->state(fn (Payment $record): string => (string) $record->amount),
        ];
    }

    public static function modifyQuery(Builder $query): Builder
    {
        return $query
            ->countedAsIncome()
            ->with(['membership.member', 'membership.plan']);
    }

    public function getFileName(Export $export): string
    {
        return 'pagos-'.now()->format('Y-m-d').'-'.$export->getKey();
    }
}
