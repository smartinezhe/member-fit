<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Actions\GetIncomeByMonth;
use App\Enums\Role;
use App\Models\User;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Ingresos por mes de los últimos 6 meses, en COP (RF-22, RN-09). Solo el administrador.
 *
 * Solo configura la interfaz: la serie (pagos de membresías no anuladas, con
 * cero en los meses sin pagos) la calcula GetIncomeByMonth.
 */
class IncomeChart extends ChartWidget
{
    protected static ?int $sort = 4;

    protected ?string $heading = 'Ingresos por mes, COP (últimos 6 meses)';

    public static function canView(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->hasRole(Role::Admin);
    }

    protected function getData(): array
    {
        $series = app(GetIncomeByMonth::class)->handle(6);

        return [
            'datasets' => [
                [
                    'label' => 'Ingresos',
                    'data' => array_values($series),
                ],
            ],
            // «-01» fija el día: así el mes no se desborda a fin de mes.
            'labels' => array_map(
                fn (string $month): string => Carbon::parse("{$month}-01")->translatedFormat('M Y'),
                array_keys($series),
            ),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
