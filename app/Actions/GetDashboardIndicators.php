<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\MembershipStatus;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use App\Support\DashboardIndicators;

/**
 * Calcula los indicadores del panel para un usuario (RF-21).
 *
 * - Socios vigentes y por vencer: estados Vigente y Por vencer de RN-05, los
 *   mismos del badge y los filtros de la tabla de socios.
 * - Asistencias de hoy: asistencias con attended_on = hoy.
 * - Ingresos del mes: mes calendario actual, por paid_at en America/Bogota, de
 *   pagos de membresías no anuladas (RN-09). Solo se calculan si el usuario
 *   puede ver pagos; si no, quedan en null.
 *
 * El entrenador ve únicamente lo de sus socios asignados (RF-23), por los scopes
 * visibleTo() de Member y Attendance.
 */
class GetDashboardIndicators
{
    public function handle(User $user): DashboardIndicators
    {
        return new DashboardIndicators(
            validMembers: Member::query()
                ->visibleTo($user)
                ->inStatus(MembershipStatus::Valid)
                ->count(),
            expiringSoonMembers: Member::query()
                ->visibleTo($user)
                ->inStatus(MembershipStatus::ExpiringSoon)
                ->count(),
            attendancesToday: Attendance::query()
                ->visibleTo($user)
                ->where('attended_on', today()->toDateString())
                ->count(),
            incomeThisMonth: $user->can('viewAny', Payment::class)
                ? $this->incomeThisMonth()
                : null,
        );
    }

    private function incomeThisMonth(): float
    {
        return (float) Payment::query()
            ->countedAsIncome()
            ->paidBetween(today()->startOfMonth(), today()->endOfMonth())
            ->sum('amount');
    }
}
