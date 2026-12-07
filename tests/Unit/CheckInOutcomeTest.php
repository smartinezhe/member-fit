<?php

declare(strict_types=1);

use App\Enums\CheckInOutcome;

/*
| Prueba pura (sin aplicación ni base de datos): solo Allowed y AlreadyCheckedIn
| dejan entrar al socio; los tres resultados denegados no (RF-17, RN-06).
*/

it('indica si el resultado del check-in concede acceso', function (CheckInOutcome $outcome, bool $grantsAccess): void {
    expect($outcome->grantsAccess())->toBe($grantsAccess);
})->with([
    'permitido' => [CheckInOutcome::Allowed, true],
    'ya ingresó hoy' => [CheckInOutcome::AlreadyCheckedIn, true],
    'membresía vencida' => [CheckInOutcome::Expired, false],
    'sin membresía' => [CheckInOutcome::NoMembership, false],
    'socio no encontrado' => [CheckInOutcome::NotFound, false],
]);
