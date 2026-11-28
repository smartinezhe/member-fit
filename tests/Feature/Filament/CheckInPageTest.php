<?php

declare(strict_types=1);

use App\Enums\DocumentType;
use App\Filament\Pages\CheckIn;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Plan;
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
function checkInPageMember(string $endsOn, array $attributes = [], ?Plan $plan = null): Member
{
    $member = Member::factory()->create($attributes);

    Membership::factory()->for($member)->create([
        'plan_id' => ($plan ?? Plan::factory()->create())->id,
        'starts_on' => Carbon::parse($endsOn)->subDays(29)->toDateString(),
        'ends_on' => $endsOn,
    ]);

    return $member;
}

// --- Autorización por rol (RF-07, RNF-02) ---

it('opens the check-in page for admins and receptionists', function (string $state) {
    $this->actingAs(User::factory()->{$state}()->create())
        ->get('/admin/check-in')
        ->assertSuccessful();
})->with(['admin', 'receptionist']);

it('returns 403 on the check-in page for trainers', function () {
    $this->actingAs(User::factory()->trainer()->create())
        ->get('/admin/check-in')
        ->assertForbidden();
});

// --- Resultados (RF-16, RF-17) ---

it('allows a member searched by exact document, shows the result and records it (RF-16, RF-17)', function () {
    $user = User::factory()->receptionist()->create();
    $this->actingAs($user);
    $member = checkInPageMember(
        '2026-12-23',
        ['document_number' => '1234567890', 'first_name' => 'Ana', 'last_name' => 'Gómez'],
        Plan::factory()->create(['name' => 'Mensual']),
    );

    Livewire::test(CheckIn::class)
        ->set('search', '1234567890')
        ->call('submit')
        ->assertSee('Permitido')
        ->assertSee('Ana Gómez')
        ->assertSee('Plan: Mensual')
        ->assertSee('Días restantes: 29')
        ->assertSet('search', '');

    $attendance = Attendance::query()->where('member_id', $member->id)->sole();

    expect($attendance->checked_in_by)->toBe($user->id);
});

it('denies an expired membership showing the first day without access (RF-17)', function () {
    $this->actingAs(User::factory()->receptionist()->create());
    checkInPageMember('2026-11-23', ['document_number' => '1234567890']);

    Livewire::test(CheckIn::class)
        ->set('search', '1234567890')
        ->call('submit')
        ->assertSee('Denegado')
        ->assertSee('Membresía vencida desde 24/11/2026');

    $this->assertDatabaseCount('attendances', 0);
});

it('denies a member without a membership (RF-17)', function () {
    $this->actingAs(User::factory()->receptionist()->create());
    Member::factory()->create(['document_number' => '1234567890']);

    Livewire::test(CheckIn::class)
        ->set('search', '1234567890')
        ->call('submit')
        ->assertSee('Denegado')
        ->assertSee('El socio no tiene una membresía vigente');

    $this->assertDatabaseCount('attendances', 0);
});

it('denies a member that is not found (RF-17)', function () {
    $this->actingAs(User::factory()->receptionist()->create());

    Livewire::test(CheckIn::class)
        ->set('search', '999999999')
        ->call('submit')
        ->assertSee('Denegado')
        ->assertSee('No se encontró ningún socio');

    $this->assertDatabaseCount('attendances', 0);
});

it('warns when the membership expires within N days (RF-17, RN-07)', function () {
    $this->actingAs(User::factory()->receptionist()->create());
    checkInPageMember('2026-11-27', ['document_number' => '1234567890']);

    Livewire::test(CheckIn::class)
        ->set('search', '1234567890')
        ->call('submit')
        ->assertSee('Permitido')
        ->assertSee('Atención: su membresía vence en 3 días');
});

it('reports the first time on a second attempt the same day (RN-06)', function () {
    $this->actingAs(User::factory()->receptionist()->create());
    checkInPageMember('2026-12-23', ['document_number' => '1234567890']);

    $page = Livewire::test(CheckIn::class)
        ->set('search', '1234567890')
        ->call('submit');

    $this->travelTo('2026-11-24 15:30:00');

    $page->set('search', '1234567890')
        ->call('submit')
        ->assertSee('Ya ingresó hoy')
        ->assertSee('Ya había ingresado hoy a las 10:00');

    $this->assertDatabaseCount('attendances', 1);
});

// --- Lista para elegir (RF-16, decisión 1A) ---

it('lists the matches on a partial text and checks in only the chosen one (RF-16)', function () {
    $this->actingAs(User::factory()->receptionist()->create());
    checkInPageMember('2026-12-23', ['first_name' => 'Ana', 'last_name' => 'Zapata']);
    $chosen = checkInPageMember('2026-12-23', ['first_name' => 'Luis', 'last_name' => 'Zapata']);

    Livewire::test(CheckIn::class)
        ->set('search', 'Zapata')
        ->call('submit')
        ->assertSee('Seleccione al socio')
        ->assertSee('Ana Zapata')
        ->assertSee('Luis Zapata')
        ->assertSet('feedback', null);

    $this->assertDatabaseCount('attendances', 0);

    Livewire::test(CheckIn::class)
        ->set('candidateIds', [$chosen->id])
        ->call('select', $chosen->id)
        ->assertSee('Permitido')
        ->assertSee('Luis Zapata')
        ->assertSet('candidateIds', []);

    expect(Attendance::query()->pluck('member_id')->all())->toBe([$chosen->id]);
});

it('lists to choose when the same number exists with different document types (RF-16)', function () {
    $this->actingAs(User::factory()->receptionist()->create());
    checkInPageMember('2026-12-23', ['document_type' => DocumentType::CC, 'document_number' => '1234567890']);
    checkInPageMember('2026-12-23', ['document_type' => DocumentType::PA, 'document_number' => '1234567890']);

    Livewire::test(CheckIn::class)
        ->set('search', '1234567890')
        ->call('submit')
        ->assertSee('Seleccione al socio')
        ->assertSet('feedback', null);

    $this->assertDatabaseCount('attendances', 0);
});

it('ignores a blank search without errors', function () {
    $this->actingAs(User::factory()->receptionist()->create());

    Livewire::test(CheckIn::class)
        ->set('search', '   ')
        ->call('submit')
        ->assertSet('feedback', null)
        ->assertSet('candidateIds', []);

    $this->assertDatabaseCount('attendances', 0);
});

// --- Últimas asistencias del día (RF-18) ---

it('shows only the ten latest attendances of today, newest first (RF-18)', function () {
    $this->actingAs(User::factory()->receptionist()->create());

    $yesterday = Attendance::factory()->create([
        'attended_on' => '2026-11-23',
        'checked_in_at' => '2026-11-23 18:00:00',
    ]);
    $today = collect(range(0, 11))->map(fn (int $minute) => Attendance::factory()->create([
        'attended_on' => '2026-11-24',
        'checked_in_at' => Carbon::parse('2026-11-24 06:00:00')->addMinutes($minute),
    ]));

    $recent = Livewire::test(CheckIn::class)->instance()->recentAttendances;

    expect($recent)->toHaveCount(10)
        ->and($recent->first()->id)->toBe($today->last()->id)
        ->and($recent->pluck('id')->all())->not->toContain($yesterday->id, $today->first()->id);
});
