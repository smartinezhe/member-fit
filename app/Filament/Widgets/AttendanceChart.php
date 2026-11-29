<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Actions\GetAttendanceByDay;
use App\Enums\Role;
use App\Models\User;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Asistencias por día de los últimos 30 días (RF-22). Solo el administrador.
 *
 * Solo configura la interfaz: la serie (con ceros en los días sin asistencias)
 * la calcula GetAttendanceByDay.
 */
class AttendanceChart extends ChartWidget
{
    protected static ?int $sort = 3;

    protected ?string $heading = 'Asistencias por día (últimos 30 días)';

    public static function canView(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->hasRole(Role::Admin);
    }

    protected function getData(): array
    {
        $series = app(GetAttendanceByDay::class)->handle(30);

        return [
            'datasets' => [
                [
                    'label' => 'Asistencias',
                    'data' => array_values($series),
                ],
            ],
            'labels' => array_map(
                fn (string $date): string => Carbon::parse($date)->format('d/m'),
                array_keys($series),
            ),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
