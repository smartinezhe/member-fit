<?php

declare(strict_types=1);

namespace App\Filament\Resources\Payments\Tables;

use App\Actions\GenerateIncomePdf;
use App\Enums\PaymentMethod;
use App\Filament\Actions\PdfExportAction;
use App\Filament\Exports\PaymentExporter;
use App\Filament\Filters\DateRangeFilter;
use App\Models\Payment;
use App\Models\Plan;
use Filament\Actions\ExportAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Tabla de pagos (RF-15, RN-09).
 *
 * Solo configura la interfaz. Qué cuenta como ingreso lo define el scope
 * Payment::countedAsIncome() (pagos de membresías no anuladas) y el rango de
 * fechas lo resuelve Payment::paidBetween(); ambos viven en el modelo y los
 * reutilizarán los indicadores y los reportes. El total de la columna de
 * valor se calcula sobre lo filtrado, y por usar la misma consulta siempre
 * coincide con la suma de las filas visibles.
 */
class PaymentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->countedAsIncome()
                ->with(['membership.member', 'membership.plan']))
            ->columns([
                TextColumn::make('paid_at')
                    ->label('Fecha de pago')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('membership.member.full_name')
                    ->label('Socio')
                    ->placeholder('—'),
                TextColumn::make('membership.plan.name')
                    ->label('Plan'),
                TextColumn::make('method')
                    ->label('Método de pago'),
                TextColumn::make('amount')
                    ->label('Valor')
                    ->money('COP')
                    ->sortable()
                    ->summarize(Sum::make('total')->label('Total')->money('COP')),
            ])
            ->filters([
                // Abre con el mes actual; un extremo vacío deja el rango abierto (RF-15, RN-09).
                DateRangeFilter::make(
                    'paid_between',
                    'Fecha de pago',
                    fn (Builder $query, ?Carbon $from, ?Carbon $until): Builder => $query->paidBetween($from, $until),
                ),
                SelectFilter::make('plan')
                    ->label('Plan')
                    ->options(fn (): array => Plan::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('membership', fn (Builder $membership) => $membership->where('plan_id', $data['value']))
                        : $query),
                SelectFilter::make('method')
                    ->label('Método de pago')
                    ->options(PaymentMethod::class),
            ])
            // Exporta el listado tal como se ve, con sus filtros (RF-25, DP-11). Solo el administrador.
            ->headerActions([
                ExportAction::make()
                    ->exporter(PaymentExporter::class)
                    ->label('Exportar a Excel')
                    ->icon(Heroicon::TableCells)
                    ->color('success')
                    ->extraAttributes(['class' => 'memberfit-export-excel'])
                    ->columnMapping(false)
                    ->authorize('export'),
                PdfExportAction::make(
                    filter: 'paid_between',
                    fileName: 'pagos',
                    model: Payment::class,
                    generate: fn (Builder $query, ?Carbon $from, ?Carbon $until, string $generatedBy): string => app(GenerateIncomePdf::class)->handle($query, $from, $until, $generatedBy),
                ),
            ])
            ->defaultSort('paid_at', 'desc')
            ->defaultPaginationPageOption(25);
    }
}
