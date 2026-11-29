<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Actions\GetDashboardIndicators;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

/**
 * Indicadores del panel (RF-21).
 *
 * Solo configura la interfaz: los cálculos viven en GetDashboardIndicators, que
 * ya acota por rol. Todos los roles ven socios vigentes, por vencer y
 * asistencias de hoy (el entrenador, solo de sus socios, RF-23); los ingresos
 * del mes los ve únicamente el administrador.
 */
class DashboardStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return [];
        }

        $indicators = app(GetDashboardIndicators::class)->handle($user);

        $stats = [
            Stat::make('Socios vigentes', $indicators->validMembers)
                ->description('Con membresía al día')
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('success'),
            Stat::make('Socios por vencer', $indicators->expiringSoonMembers)
                ->description('Vencen en los próximos '.config('memberfit.expiry_alert_days').' días')
                ->descriptionIcon('heroicon-m-clock')
                ->color('warning'),
            Stat::make('Asistencias de hoy', $indicators->attendancesToday)
                ->description('Ingresos registrados hoy')
                ->descriptionIcon('heroicon-m-arrow-right-end-on-rectangle')
                ->color('info'),
        ];

        // Solo el administrador ve los ingresos (la Action devuelve null al resto).
        if ($indicators->incomeThisMonth !== null) {
            $stats[] = Stat::make('Ingresos del mes', '$ '.number_format($indicators->incomeThisMonth, 0, ',', '.'))
                ->description('COP, mes actual')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('primary');
        }

        return $stats;
    }
}
