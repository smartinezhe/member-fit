<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\User;

/**
 * Autorización de asistencias (RF-07, RF-16, RF-19, RF-23).
 *
 * - create: es la habilidad de hacer check-in; la tienen el administrador y el
 *   recepcionista. La página de check-in la usa para decidir quién entra.
 * - Ver: administrador y recepcionista, todas; el entrenador, solo las de sus
 *   socios asignados (RF-23). El acotamiento de las listas lo hace
 *   Attendance::visibleTo().
 * - delete: solo el administrador, para corregir una asistencia registrada por
 *   error (RF-19). Es una eliminación real: la tabla no tiene eliminación lógica.
 * - Nadie edita una asistencia: se registra o se elimina.
 */
class AttendancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Admin, Role::Receptionist, Role::Trainer);
    }

    public function view(User $user, Attendance $attendance): bool
    {
        if ($user->hasRole(Role::Admin, Role::Receptionist)) {
            return true;
        }

        // El entrenador solo ve las de sus socios asignados (RF-23).
        return $user->hasRole(Role::Trainer)
            && Member::withTrashed()
                ->whereKey($attendance->member_id)
                ->where('trainer_id', $user->id)
                ->exists();
    }

    /** Hacer check-in (RF-16, RF-17): administrador y recepcionista. */
    public function create(User $user): bool
    {
        return $user->hasRole(Role::Admin, Role::Receptionist);
    }

    /** Exportar el listado a Excel (RF-24): solo el administrador. */
    public function export(User $user): bool
    {
        return $user->hasRole(Role::Admin);
    }

    public function update(User $user, Attendance $attendance): bool
    {
        return false;
    }

    /** Corregir una asistencia registrada por error: solo el administrador (RF-19). */
    public function delete(User $user, Attendance $attendance): bool
    {
        return $user->hasRole(Role::Admin);
    }

    public function restore(User $user, Attendance $attendance): bool
    {
        return false;
    }

    public function forceDelete(User $user, Attendance $attendance): bool
    {
        return false;
    }
}
