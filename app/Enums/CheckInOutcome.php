<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Resultado de un intento de check-in (RF-17, RN-06).
 *
 * Solo Allowed crea una asistencia. AlreadyCheckedIn también deja entrar al
 * socio, pero informa la hora del primer ingreso del día sin crear otro registro.
 * Los intentos denegados no se registran (RN-06, DP-05).
 */
enum CheckInOutcome: string
{
    /** Ingreso permitido: se registró la asistencia del día. */
    case Allowed = 'allowed';

    /** Ya había ingresado hoy: se informa la hora del primero, sin registro nuevo (RN-06). */
    case AlreadyCheckedIn = 'already_checked_in';

    /** Denegado: la última membresía venció (RN-01). */
    case Expired = 'expired';

    /** Denegado: el socio no tiene ninguna membresía vigente (RN-01). */
    case NoMembership = 'no_membership';

    /** Denegado: el socio no existe o fue eliminado lógicamente (RN-06). */
    case NotFound = 'not_found';

    /** Indica si el socio puede entrar al gimnasio. */
    public function grantsAccess(): bool
    {
        return match ($this) {
            self::Allowed, self::AlreadyCheckedIn => true,
            self::Expired, self::NoMembership, self::NotFound => false,
        };
    }
}
