<?php

declare(strict_types=1);

use App\Actions\RegisterCheckIn;
use App\Enums\CheckInOutcome;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use App\Support\CheckInResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Fecha fija: hoy = 24/11/2026 10:00 (America/Bogota); umbral N = 7.
beforeEach(function () {
    $this->travelTo('2026-11-24 10:00:00');
});

/** Socio con una membresía de 30 días que vence en la fecha dada. */
function checkInMember(string $endsOn, ?Plan $plan = null): Member
{
    $member = Member::factory()->create();

    Membership::factory()->for($member)->create([
        'plan_id' => ($plan ?? Plan::factory()->create())->id,
        'starts_on' => Carbon::parse($endsOn)->subDays(29)->toDateString(),
        'ends_on' => $endsOn,
    ]);

    return $member;
}

function runCheckIn(Member $member): CheckInResult
{
    return app(RegisterCheckIn::class)->handle($member, User::factory()->receptionist()->create());
}

// --- Ingreso permitido (RN-01, RN-06) ---

it('allows a member with a current membership and records the attendance (RN-06)', function () {
    $plan = Plan::factory()->create(['name' => 'Mensual']);
    $member = checkInMember('2026-12-23', $plan);
    $receptionist = User::factory()->receptionist()->create();

    $result = app(RegisterCheckIn::class)->handle($member, $receptionist);

    expect($result->outcome)->toBe(CheckInOutcome::Allowed)
        ->and($result->member->is($member))->toBeTrue()
        ->and($result->membership->plan->name)->toBe('Mensual')
        ->and($result->daysRemaining)->toBe(29)
        ->and($result->isExpiringSoon)->toBeFalse()
        ->and($result->checkedInAt->toDateTimeString())->toBe('2026-11-24 10:00:00');

    $attendance = Attendance::query()->where('member_id', $member->id)->sole();

    expect($attendance->attended_on->toDateString())->toBe('2026-11-24')
        ->and($attendance->checked_in_by)->toBe($receptionist->id);
});

it('allows and warns around the expiry threshold N (RF-17, RN-01, RN-07)', function (string $endsOn, int $days, bool $soon) {
    $result = runCheckIn(checkInMember($endsOn));

    expect($result->outcome)->toBe(CheckInOutcome::Allowed)
        ->and($result->daysRemaining)->toBe($days)
        ->and($result->isExpiringSoon)->toBe($soon);
})->with([
    'last day: ends today' => ['2026-11-24', 0, true],
    'ends today + N' => ['2026-12-01', 7, true],
    'ends today + N + 1' => ['2026-12-02', 8, false],
]);

// --- Denegado: no se registra nada (RN-06) ---

it('denies an expired membership from the day after and records nothing (RN-01)', function () {
    $result = runCheckIn(checkInMember('2026-11-23'));

    expect($result->outcome)->toBe(CheckInOutcome::Expired)
        ->and($result->outcome->grantsAccess())->toBeFalse()
        ->and($result->expiresOn->toDateString())->toBe('2026-11-23')
        ->and($result->daysRemaining)->toBeNull();

    $this->assertDatabaseCount('attendances', 0);
});

it('denies a member without memberships and records nothing (RN-01)', function () {
    $result = runCheckIn(Member::factory()->create());

    expect($result->outcome)->toBe(CheckInOutcome::NoMembership)
        ->and($result->outcome->grantsAccess())->toBeFalse();

    $this->assertDatabaseCount('attendances', 0);
});

it('denies a member whose only membership is cancelled (RN-01, RN-08)', function () {
    $member = Member::factory()->create();
    Membership::factory()->for($member)->cancelled()->create([
        'starts_on' => '2026-11-11',
        'ends_on' => '2026-12-10',
    ]);

    $result = runCheckIn($member);

    expect($result->outcome)->toBe(CheckInOutcome::NoMembership);

    $this->assertDatabaseCount('attendances', 0);
});

it('treats a soft deleted member as not found (RN-06)', function () {
    $member = checkInMember('2026-12-23');
    $member->delete();

    $result = runCheckIn($member);

    expect($result->outcome)->toBe(CheckInOutcome::NotFound)
        ->and($result->member)->toBeNull();

    $this->assertDatabaseCount('attendances', 0);
});

// --- Vigencia con varias membresías (RN-02, RN-05, RN-08) ---

it('uses the previous membership when the newest one is cancelled (RN-08)', function () {
    $member = Member::factory()->create();
    Membership::factory()->for($member)->create(['starts_on' => '2026-11-11', 'ends_on' => '2026-12-10']);
    Membership::factory()->for($member)->cancelled()->create(['starts_on' => '2026-12-11', 'ends_on' => '2027-01-09']);

    $result = runCheckIn($member);

    expect($result->outcome)->toBe(CheckInOutcome::Allowed)
        ->and($result->expiresOn->toDateString())->toBe('2026-12-10')
        ->and($result->daysRemaining)->toBe(16);
});

it('bases the warning on the last membership and shows the current plan (RF-17, 2A)', function () {
    $current = Plan::factory()->create(['name' => 'Actual']);
    $next = Plan::factory()->create(['name' => 'Siguiente']);
    $member = Member::factory()->create();
    Membership::factory()->for($member)->create([
        'plan_id' => $current->id,
        'starts_on' => '2026-10-28',
        'ends_on' => '2026-11-26',
    ]);
    Membership::factory()->for($member)->create([
        'plan_id' => $next->id,
        'starts_on' => '2026-11-27',
        'ends_on' => '2026-12-26',
    ]);

    $result = runCheckIn($member);

    // La vigente vence en 2 días, pero ya hay otra a continuación: sin aviso.
    expect($result->outcome)->toBe(CheckInOutcome::Allowed)
        ->and($result->membership->plan->name)->toBe('Actual')
        ->and($result->expiresOn->toDateString())->toBe('2026-12-26')
        ->and($result->daysRemaining)->toBe(32)
        ->and($result->isExpiringSoon)->toBeFalse();
});

// --- Una asistencia por socio y día (RN-06, RNF-03) ---

it('reports the first time on a second attempt the same day without a new record (RN-06)', function () {
    $member = checkInMember('2026-12-23');
    runCheckIn($member);

    $this->travelTo('2026-11-24 15:30:00');
    $second = runCheckIn($member);

    expect($second->outcome)->toBe(CheckInOutcome::AlreadyCheckedIn)
        ->and($second->outcome->grantsAccess())->toBeTrue()
        ->and($second->checkedInAt->toDateTimeString())->toBe('2026-11-24 10:00:00');

    $this->assertDatabaseCount('attendances', 1);
});

it('records a new attendance the next day (RN-06)', function () {
    $member = checkInMember('2026-12-23');
    runCheckIn($member);

    $this->travelTo('2026-11-25 08:00:00');
    $next = runCheckIn($member);

    expect($next->outcome)->toBe(CheckInOutcome::Allowed);

    $this->assertDatabaseCount('attendances', 2);
});

it('treats a simultaneous duplicate as already checked in (RN-06, RNF-03)', function () {
    $member = checkInMember('2026-12-23');
    $other = User::factory()->receptionist()->create();

    // Simula la petición simultánea: justo antes de que la Action inserte su
    // asistencia, otra ya insertó la del mismo socio y día.
    Attendance::creating(function () use ($member, $other): void {
        DB::table('attendances')->insert([
            'member_id' => $member->id,
            'checked_in_by' => $other->id,
            'attended_on' => '2026-11-24',
            'checked_in_at' => '2026-11-24 09:00:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    try {
        $result = runCheckIn($member);
    } finally {
        Attendance::flushEventListeners();
    }

    expect($result->outcome)->toBe(CheckInOutcome::AlreadyCheckedIn)
        ->and($result->checkedInAt->toDateTimeString())->toBe('2026-11-24 09:00:00');

    $this->assertDatabaseCount('attendances', 1);
});
