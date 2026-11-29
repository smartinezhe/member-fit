<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Attendance;

/**
 * Asistencias por día de los últimos N días, hoy incluido (RF-22).
 *
 * Devuelve una entrada por día, de más antiguo a más reciente, con cero en los
 * días sin asistencias para que el gráfico no tenga huecos.
 */
class GetAttendanceByDay
{
    /**
     * @return array<string, int> Fecha (Y-m-d) => cantidad de asistencias.
     */
    public function handle(int $days = 30): array
    {
        $end = today();
        $start = $end->copy()->subDays($days - 1);

        // toBase(): se trabaja con filas crudas para que la fecha llegue como
        // cadena Y-m-d y no como Carbon (el cast del modelo rompería la clave).
        $counts = Attendance::query()
            ->whereBetween('attended_on', [$start->toDateString(), $end->toDateString()])
            ->toBase()
            ->selectRaw('attended_on, COUNT(*) as total')
            ->groupBy('attended_on')
            ->pluck('total', 'attended_on');

        $series = [];

        for ($offset = 0; $offset < $days; $offset++) {
            $date = $start->copy()->addDays($offset)->toDateString();
            $series[$date] = (int) ($counts[$date] ?? 0);
        }

        return $series;
    }
}
