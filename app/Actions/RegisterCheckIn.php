<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\CheckInOutcome;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\Membership;
use App\Models\User;
use App\Support\CheckInResult;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

/**
 * Valida la vigencia de un socio y registra su asistencia del día (RF-17).
 *
 * Reglas que aplica:
 * - RN-01: puede ingresar si tiene una membresía no anulada vigente hoy
 *   (fechas inclusivas, zona America/Bogota).
 * - RN-06: una sola asistencia por socio y día. Un segundo intento informa la
 *   hora del primero sin crear otro registro. Los intentos denegados no se
 *   registran. Un socio eliminado lógicamente se trata como no encontrado.
 * - RF-17: los días restantes y el aviso se calculan con el vencimiento de la
 *   ÚLTIMA membresía no anulada (el mismo del estado del socio, RN-05), no con
 *   el de la vigente hoy: así un socio con una renovación ya registrada a
 *   continuación no recibe aviso de vencimiento.
 * - RN-07: el aviso se da cuando faltan N días o menos.
 *
 * No usa transacción: el registro es un único INSERT y la garantía final de
 * una asistencia por socio y día es el índice único de la base de datos
 * (RNF-03). Si dos peticiones llegan a la vez, la segunda falla por ese
 * índice y se trata como «ya ingresó hoy».
 *
 * Esta Action NO autoriza: quién puede hacer check-in (administrador y
 * recepcionista) lo decide la capa de interfaz con su Policy.
 */
class RegisterCheckIn
{
    public function handle(Member $member, User $checkedInBy): CheckInResult
    {
        // Se relee el socio: pudo eliminarse entre la búsqueda y el registro.
        $member = Member::query()->find($member->getKey());

        if ($member === null) {
            return CheckInResult::notFound();
        }

        $today = today();
        $todayDate = $today->toDateString();

        $latestEndsOn = $member->memberships()->notCancelled()->max('ends_on');

        if ($latestEndsOn === null) {
            return new CheckInResult(CheckInOutcome::NoMembership, $member);
        }

        $expiresOn = Carbon::parse($latestEndsOn)->startOfDay();

        // Membresía vigente hoy (RN-01): de ella sale el plan que se muestra.
        $current = $member->memberships()
            ->notCancelled()
            ->where('starts_on', '<=', $todayDate)
            ->where('ends_on', '>=', $todayDate)
            ->with('plan')
            ->orderByDesc('ends_on')
            ->first();

        if ($current === null) {
            // Con renovaciones continuas (RN-02) y anulación solo de la más
            // reciente (RN-08), no puede haber una membresía futura sin una
            // vigente delante; si ocurriera (datos tocados a mano), se trata
            // como sin membresía vigente.
            return $expiresOn->lt($today)
                ? new CheckInResult(CheckInOutcome::Expired, $member, expiresOn: $expiresOn)
                : new CheckInResult(CheckInOutcome::NoMembership, $member);
        }

        $daysRemaining = (int) $today->diffInDays($expiresOn);
        $isExpiringSoon = $daysRemaining <= (int) config('memberfit.expiry_alert_days');

        $existing = $this->attendanceOn($member, $todayDate);

        if ($existing !== null) {
            return $this->result(CheckInOutcome::AlreadyCheckedIn, $member, $current, $expiresOn, $daysRemaining, $isExpiringSoon, $existing);
        }

        try {
            $attendance = Attendance::query()->create([
                'member_id' => $member->getKey(),
                'checked_in_by' => $checkedInBy->getKey(),
                'attended_on' => $todayDate,
                'checked_in_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            // Otra petición registró al socio hoy justo antes que esta (RNF-03).
            $existing = $this->attendanceOn($member, $todayDate);

            if ($existing === null) {
                throw $exception;
            }

            return $this->result(CheckInOutcome::AlreadyCheckedIn, $member, $current, $expiresOn, $daysRemaining, $isExpiringSoon, $existing);
        }

        return $this->result(CheckInOutcome::Allowed, $member, $current, $expiresOn, $daysRemaining, $isExpiringSoon, $attendance);
    }

    /** Asistencia del socio en un día dado, si existe. */
    private function attendanceOn(Member $member, string $date): ?Attendance
    {
        return Attendance::query()
            ->where('member_id', $member->getKey())
            ->where('attended_on', $date)
            ->first();
    }

    private function result(
        CheckInOutcome $outcome,
        Member $member,
        Membership $current,
        Carbon $expiresOn,
        int $daysRemaining,
        bool $isExpiringSoon,
        Attendance $attendance,
    ): CheckInResult {
        return new CheckInResult(
            outcome: $outcome,
            member: $member,
            membership: $current,
            expiresOn: $expiresOn,
            daysRemaining: $daysRemaining,
            isExpiringSoon: $isExpiringSoon,
            checkedInAt: $attendance->checked_in_at,
        );
    }
}
