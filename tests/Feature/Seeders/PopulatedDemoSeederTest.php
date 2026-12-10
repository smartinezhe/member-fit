<?php

declare(strict_types=1);

use App\Actions\RegisterCheckIn;
use App\Enums\CheckInOutcome;
use App\Enums\MembershipStatus;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\PopulatedDemoSeeder;

/*
| Prueba de humo del seeder de demostración ampliada con pocos socios:
| comprueba que las inserciones masivas respetan las reglas (un pago por
| membresía, RN-04; asistencias solo de socios con membresía, RN-01; ninguna
| hoy ni con fecha futura), que los socios de estado fijo sirven para probar
| el check-in y que es idempotente.
*/

function runPopulatedDemoSeeder(int $members): void
{
    $seeder = new PopulatedDemoSeeder;
    $seeder->totalMembers = $members;
    $seeder->run();
}

it('genera socios, membresías, pagos y asistencias coherentes', function (): void {
    $this->seed(AdminUserSeeder::class);

    runPopulatedDemoSeeder(40);

    expect(Member::query()->count())->toBe(40)
        ->and(Membership::query()->count())->toBeGreaterThan(0)
        ->and(Payment::query()->count())->toBe(Membership::query()->count())
        ->and(Membership::query()->doesntHave('payment')->count())->toBe(0)
        ->and(Membership::query()->where('starts_on', '>', today()->toDateString())->count())->toBe(0)
        ->and(Attendance::query()->count())->toBeGreaterThan(0)
        ->and(Attendance::query()->whereDoesntHave('member.memberships')->count())->toBe(0)
        ->and(Attendance::query()->where('attended_on', today()->toDateString())->count())->toBe(0);
});

it('deja los tres primeros socios con un estado fijo para probar el check-in', function (): void {
    $this->seed(AdminUserSeeder::class);

    runPopulatedDemoSeeder(40);

    $status = fn (string $document): MembershipStatus => Member::query()
        ->where('document_number', $document)
        ->firstOrFail()
        ->status;

    expect($status('3100000001'))->toBe(MembershipStatus::Valid)
        ->and($status('3100000002'))->toBe(MembershipStatus::Expired)
        ->and($status('3100000003'))->toBe(MembershipStatus::NoMembership);
});

it('permite el check-in de hoy del socio vigente fijo', function (): void {
    $this->seed(AdminUserSeeder::class);

    runPopulatedDemoSeeder(40);

    $admin = User::query()->where('email', 'admin@memberfit.test')->firstOrFail();
    $member = Member::query()->where('document_number', '3100000001')->firstOrFail();

    $result = app(RegisterCheckIn::class)->handle($member, $admin);

    expect($result->outcome)->toBe(CheckInOutcome::Allowed);
});

it('no duplica los socios si se ejecuta dos veces', function (): void {
    $this->seed(AdminUserSeeder::class);

    runPopulatedDemoSeeder(40);
    runPopulatedDemoSeeder(40);

    expect(Member::query()->count())->toBe(40);
});
