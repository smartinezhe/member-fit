<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * Resultado de un intento de check-in (RF-17, RN-06).
 *
 * Solo Allowed crea una asistencia. AlreadyCheckedIn también deja entrar al
 * socio, pero informa la hora del primer ingreso del día sin crear otro registro.
 * Los intentos denegados no se registran (RN-06, DP-05).
 */
enum CheckInOutcome: string implements HasColor, HasIcon, HasLabel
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

    /** Texto grande del resultado (RF-17). El detalle del motivo lo redacta la pantalla. */
    public function getLabel(): ?string
    {
        return match ($this) {
            self::Allowed => 'Permitido',
            self::AlreadyCheckedIn => 'Ya ingresó hoy',
            self::Expired, self::NoMembership, self::NotFound => 'Denegado',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Allowed => 'success',
            self::AlreadyCheckedIn => 'info',
            self::Expired, self::NoMembership, self::NotFound => 'danger',
        };
    }

    /** El resultado se distingue por icono y texto, no solo por color (RNF-05). */
    public function getIcon(): ?string
    {
        return match ($this) {
            self::Allowed => 'heroicon-m-check-circle',
            self::AlreadyCheckedIn => 'heroicon-m-information-circle',
            self::Expired, self::NoMembership, self::NotFound => 'heroicon-m-x-circle',
        };
    }
}
