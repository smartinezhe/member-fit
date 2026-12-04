<?php

declare(strict_types=1);

namespace App\Filament\Filters;

use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Filtro de rango de fechas que abre con el mes actual (RF-15, RF-24, RF-25).
 *
 * Los listados de pagos y de asistencias lo usan para que lo que se ve en
 * pantalla sea lo que se exporta (DP-11). Los extremos son inclusivos y uno
 * vacío deja el rango abierto de ese lado. La consulta la define quien lo usa,
 * con el scope de su modelo (paidBetween, attendedBetween).
 */
class DateRangeFilter
{
    /**
     * @param  Closure(Builder, ?Carbon, ?Carbon): Builder  $apply  Aplica el rango a la consulta.
     */
    public static function make(string $name, string $label, Closure $apply): Filter
    {
        return Filter::make($name)
            ->label($label)
            ->schema([
                DatePicker::make('from')
                    ->label('Desde')
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->default(today()->startOfMonth()),
                DatePicker::make('until')
                    ->label('Hasta')
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->default(today()->endOfMonth()),
            ])
            ->query(fn (Builder $query, array $data): Builder => $apply(
                $query,
                self::toDate($data['from'] ?? null),
                self::toDate($data['until'] ?? null),
            ))
            ->indicateUsing(function (array $data) use ($label): ?string {
                $from = self::toDate($data['from'] ?? null)?->format('d/m/Y');
                $until = self::toDate($data['until'] ?? null)?->format('d/m/Y');

                return match (true) {
                    $from !== null && $until !== null => "{$label}: {$from} - {$until}",
                    $from !== null => "{$label}: desde {$from}",
                    $until !== null => "{$label}: hasta {$until}",
                    default => null,
                };
            });
    }

    /**
     * Lee el rango de un estado de filtro, con la forma ['from' => ..., 'until' => ...].
     * Un extremo vacío o ausente queda en null (rango abierto de ese lado).
     *
     * @param  array<string, mixed>|null  $state
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    public static function rangeFromState(?array $state): array
    {
        return [
            self::toDate($state['from'] ?? null),
            self::toDate($state['until'] ?? null),
        ];
    }

    private static function toDate(mixed $value): ?Carbon
    {
        return filled($value) ? Carbon::parse($value) : null;
    }
}
