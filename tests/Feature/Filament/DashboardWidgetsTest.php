<?php

declare(strict_types=1);

use App\Filament\Widgets\AttendanceChart;
use App\Filament\Widgets\DashboardStats;
use App\Filament\Widgets\ExpiringMembers;
use App\Filament\Widgets\IncomeChart;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    // Los componentes Livewire no pasan por el middleware del panel,
    // así que se indica manualmente cuál es el panel actual.
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    // Fecha fija: hoy = 24/11/2026 10:00 (America/Bogota); umbral N = 7.
    $this->travelTo('2026-11-24 10:00:00');
});

/**
 * Socio con una membresía de 30 días que vence en la fecha dada.
 *
 * @param  array<string, mixed>  $attributes
 */
function widgetMember(string $endsOn, array $attributes = []): Member
{
    $member = Member::factory()->create($attributes);

    Membership::factory()->for($member)->create([
        'starts_on' => Carbon::parse($endsOn)->subDays(29)->toDateString(),
        'ends_on' => $endsOn,
    ]);

    return $member;
}

// --- Gráficos: solo el administrador (RF-22) ---

it('shows the charts only to admins (RF-22)', function (string $state, bool $visible) {
    $this->actingAs(User::factory()->{$state}()->create());

    expect(AttendanceChart::canView())->toBe($visible)
        ->and(IncomeChart::canView())->toBe($visible);
})->with([
    'admin' => ['admin', true],
    'receptionist' => ['receptionist', false],
    'trainer' => ['trainer', false],
]);

it('renders the attendance and income charts for admins (RF-22)', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(AttendanceChart::class)->assertSee('Asistencias por día');
    Livewire::test(IncomeChart::class)->assertSee('Ingresos por mes');
});

// --- Indicadores (RF-21) ---

it('shows the indicators and the month income to admins (RF-21)', function () {
    Payment::factory()->create(['amount' => 100000, 'paid_at' => '2026-11-05 09:00:00']);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(DashboardStats::class)
        ->assertSee('Socios vigentes')
        ->assertSee('Socios por vencer')
        ->assertSee('Asistencias de hoy')
        ->assertSee('Ingresos del mes')
        ->assertSee('$ 100.000');
});

it('hides the month income from receptionists and trainers (RF-21)', function (string $state) {
    Payment::factory()->create(['amount' => 100000, 'paid_at' => '2026-11-05 09:00:00']);
    $this->actingAs(User::factory()->{$state}()->create());

    Livewire::test(DashboardStats::class)
        ->assertSee('Socios vigentes')
        ->assertSee('Asistencias de hoy')
        ->assertDontSee('Ingresos del mes')
        ->assertDontSee('$ 100.000');
})->with(['receptionist', 'trainer']);

// --- Socios por vencer (RF-20, RN-07) ---

it('lists only the members about to expire (RF-20, RN-07)', function () {
    $soon = widgetMember('2026-11-30');
    $today = widgetMember('2026-11-24');
    $valid = widgetMember('2026-12-23');
    $expired = widgetMember('2026-11-23');
    $none = Member::factory()->create();
    $this->actingAs(User::factory()->receptionist()->create());

    Livewire::test(ExpiringMembers::class)
        ->assertCanSeeTableRecords([$soon, $today])
        ->assertCanNotSeeTableRecords([$valid, $expired, $none]);
});

it('orders the members about to expire by their expiry date (RF-20)', function () {
    widgetMember('2026-11-30', ['first_name' => 'Zoila', 'last_name' => 'Tercera']);
    widgetMember('2026-11-25', ['first_name' => 'Ana', 'last_name' => 'Primera']);
    widgetMember('2026-11-27', ['first_name' => 'Luis', 'last_name' => 'Segundo']);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ExpiringMembers::class)
        ->assertSeeInOrder(['Ana Primera', 'Luis Segundo', 'Zoila Tercera']);
});

it('limits the members about to expire to the assigned ones for a trainer (RF-23)', function () {
    $trainer = User::factory()->trainer()->create();
    $mine = widgetMember('2026-11-30', ['trainer_id' => $trainer->id]);
    $other = widgetMember('2026-11-30');
    $this->actingAs($trainer);

    Livewire::test(ExpiringMembers::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$other]);
});

it('offers the renew shortcut only to who can register memberships (RF-20, RF-23)', function (string $state, bool $visible) {
    $member = widgetMember('2026-11-30', ['trainer_id' => User::factory()->trainer()]);
    $user = $state === 'trainer' ? $member->trainer : User::factory()->{$state}()->create();
    $this->actingAs($user);

    $table = Livewire::test(ExpiringMembers::class);

    $visible
        ? $table->assertTableActionVisible('renew', $member)
        : $table->assertTableActionHidden('renew', $member);
})->with([
    'admin' => ['admin', true],
    'receptionist' => ['receptionist', true],
    'trainer' => ['trainer', false],
]);
