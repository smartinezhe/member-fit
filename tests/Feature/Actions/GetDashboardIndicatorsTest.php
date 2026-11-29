<?php

declare(strict_types=1);

use App\Actions\GetDashboardIndicators;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;

// Fecha fija: hoy = 24/11/2026 10:00 (America/Bogota); umbral N = 7.
beforeEach(function () {
    $this->travelTo('2026-11-24 10:00:00');
});

/**
 * Socio con una membresía de 30 días que vence en la fecha dada.
 *
 * @param  array<string, mixed>  $attributes
 */
function indicatorsMember(string $endsOn, array $attributes = []): Member
{
    $member = Member::factory()->create($attributes);

    Membership::factory()->for($member)->create([
        'starts_on' => Carbon::parse($endsOn)->subDays(29)->toDateString(),
        'ends_on' => $endsOn,
    ]);

    return $member;
}

// --- Socios vigentes y por vencer (RF-21, RN-05) ---

it('counts valid and expiring soon members by their status (RF-21, RN-05)', function () {
    indicatorsMember('2026-12-23');
    // Último día vigente: hoy + N + 1.
    indicatorsMember('2026-12-02');
    // Por vencer: vence hoy y vence hoy + N.
    indicatorsMember('2026-11-24');
    indicatorsMember('2026-12-01');
    // Vencida y sin membresía: no cuentan.
    indicatorsMember('2026-11-23');
    Member::factory()->create();
    // Solo una membresía anulada: tampoco cuenta.
    Membership::factory()->for(Member::factory())->cancelled()->create([
        'starts_on' => '2026-11-01',
        'ends_on' => '2026-12-30',
    ]);

    $indicators = app(GetDashboardIndicators::class)->handle(User::factory()->admin()->create());

    expect($indicators->validMembers)->toBe(2)
        ->and($indicators->expiringSoonMembers)->toBe(2);
});

// --- Asistencias de hoy (RF-21) ---

it('counts only the attendances of today (RF-21)', function () {
    Attendance::factory()->count(2)->create(['attended_on' => '2026-11-24']);
    Attendance::factory()->create(['attended_on' => '2026-11-23']);

    $indicators = app(GetDashboardIndicators::class)->handle(User::factory()->receptionist()->create());

    expect($indicators->attendancesToday)->toBe(2);
});

// --- Ingresos del mes solo para el administrador (RF-21, RN-09) ---

it('shows the income of the month only to admins and leaves out cancelled memberships (RF-21, RN-09)', function () {
    Payment::factory()->create(['amount' => 80000, 'paid_at' => '2026-11-05 09:00:00']);
    Payment::factory()->create(['amount' => 20000, 'paid_at' => '2026-11-24 09:00:00']);
    // Otro mes y una membresía anulada: no cuentan.
    Payment::factory()->create(['amount' => 50000, 'paid_at' => '2026-10-31 23:59:59']);
    Payment::factory()->create([
        'amount' => 99999,
        'paid_at' => '2026-11-10 09:00:00',
        'membership_id' => Membership::factory()->cancelled(),
    ]);

    $action = app(GetDashboardIndicators::class);

    expect($action->handle(User::factory()->admin()->create())->incomeThisMonth)->toBe(100000.0)
        ->and($action->handle(User::factory()->receptionist()->create())->incomeThisMonth)->toBeNull()
        ->and($action->handle(User::factory()->trainer()->create())->incomeThisMonth)->toBeNull();
});

// --- El entrenador ve solo lo de sus socios (RF-21, RF-23) ---

it('limits the trainer indicators to the assigned members (RF-23)', function () {
    $trainer = User::factory()->trainer()->create();
    $mine = indicatorsMember('2026-12-23', ['trainer_id' => $trainer->id]);
    $other = indicatorsMember('2026-12-23');
    Attendance::factory()->for($mine)->create(['attended_on' => '2026-11-24']);
    Attendance::factory()->for($other)->create(['attended_on' => '2026-11-24']);

    $action = app(GetDashboardIndicators::class);
    $forTrainer = $action->handle($trainer);
    $forAdmin = $action->handle(User::factory()->admin()->create());

    expect($forTrainer->validMembers)->toBe(1)
        ->and($forTrainer->attendancesToday)->toBe(1)
        ->and($forAdmin->validMembers)->toBe(2)
        ->and($forAdmin->attendancesToday)->toBe(2);
});
