<?php

declare(strict_types=1);

use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;

/*
| Verifica que los datos de demostración (RNF-10) tengan la forma que
| documenta el README: reparto por estado (RN-05), un pago por membresía
| (RN-04), anuladas fuera de los ingresos (RN-08, RN-09) y roles.
*/

it('crea socios en los cuatro estados de membresía', function (): void {
    $this->seed(DatabaseSeeder::class);

    expect(Member::query()->count())->toBe(30)
        ->and(Member::query()->inStatus(MembershipStatus::Valid)->count())->toBe(14)
        ->and(Member::query()->inStatus(MembershipStatus::ExpiringSoon)->count())->toBe(5)
        ->and(Member::query()->inStatus(MembershipStatus::Expired)->count())->toBe(6)
        ->and(Member::query()->inStatus(MembershipStatus::NoMembership)->count())->toBe(5);
});

it('crea un pago por membresía y excluye las anuladas de los ingresos', function (): void {
    $this->seed(DatabaseSeeder::class);

    expect(Payment::query()->count())->toBe(Membership::query()->count())
        ->and(Membership::query()->whereNotNull('cancelled_at')->count())->toBe(3)
        ->and(Payment::query()->countedAsIncome()->count())->toBe(Payment::query()->count() - 3);
});

it('crea el administrador, un recepcionista y dos entrenadores', function (): void {
    $this->seed(DatabaseSeeder::class);

    expect(User::query()->count())->toBe(4)
        ->and(User::query()->where('role', Role::Admin->value)->count())->toBe(1)
        ->and(User::query()->where('role', Role::Receptionist->value)->count())->toBe(1)
        ->and(User::query()->where('role', Role::Trainer->value)->count())->toBe(2);
});

it('no duplica los datos si se ejecuta dos veces', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(Member::query()->count())->toBe(30);
});
