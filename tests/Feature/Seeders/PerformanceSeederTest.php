<?php

declare(strict_types=1);

use App\Models\Attendance;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Payment;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\PerformanceSeeder;

/*
| Prueba de humo del seeder de carga (RNF-04) con pocos socios: comprueba que
| las inserciones masivas respetan las reglas (un pago por membresía, RN-04;
| asistencias solo de socios con membresía, RN-01) y que es idempotente.
*/

function runPerformanceSeeder(int $members): void
{
    $seeder = new PerformanceSeeder;
    $seeder->totalMembers = $members;
    $seeder->run();
}

it('genera socios, membresías, pagos y asistencias coherentes', function (): void {
    $this->seed(AdminUserSeeder::class);

    runPerformanceSeeder(40);

    expect(Member::query()->count())->toBe(40)
        ->and(Membership::query()->count())->toBeGreaterThan(0)
        ->and(Payment::query()->count())->toBe(Membership::query()->count())
        ->and(Membership::query()->doesntHave('payment')->count())->toBe(0)
        ->and(Attendance::query()->count())->toBeGreaterThan(0)
        ->and(Attendance::query()->whereDoesntHave('member.memberships')->count())->toBe(0);
});

it('no duplica los socios de carga si se ejecuta dos veces', function (): void {
    $this->seed(AdminUserSeeder::class);

    runPerformanceSeeder(40);
    runPerformanceSeeder(40);

    expect(Member::query()->count())->toBe(40);
});
