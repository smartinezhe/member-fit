<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\CheckInOutcome;
use App\Models\Member;
use App\Models\Membership;
use Carbon\CarbonInterface;

/**
 * Resultado de RegisterCheckIn: todo lo que la pantalla necesita (RF-17).
 *
 * - membership: la membresía vigente hoy (de ahí sale el plan que se muestra).
 * - expiresOn: vencimiento de la última membresía no anulada, igual que el
 *   estado del socio (RN-05). En Expired es el último día de vigencia ya pasado.
 * - daysRemaining: expiresOn menos hoy; 0 significa «vence hoy».
 * - isExpiringSoon: faltan N días o menos (RF-17, RN-07).
 * - checkedInAt: hora del ingreso; en AlreadyCheckedIn, la del primero del día.
 */
final readonly class CheckInResult
{
    public function __construct(
        public CheckInOutcome $outcome,
        public ?Member $member = null,
        public ?Membership $membership = null,
        public ?CarbonInterface $expiresOn = null,
        public ?int $daysRemaining = null,
        public bool $isExpiringSoon = false,
        public ?CarbonInterface $checkedInAt = null,
    ) {}

    /** Socio no encontrado o eliminado lógicamente (RN-06). */
    public static function notFound(): self
    {
        return new self(CheckInOutcome::NotFound);
    }
}
