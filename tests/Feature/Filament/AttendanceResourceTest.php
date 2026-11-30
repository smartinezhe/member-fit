<?php

declare(strict_types=1);

use App\Filament\Resources\Attendances\Pages\ListAttendances;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    // Los componentes Livewire no pasan por el middleware del panel,
    // así que se indica manualmente cuál es el panel actual.
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    // Fecha fija: hoy = 24/11/2026 10:00 (America/Bogota).
    $this->travelTo('2026-11-24 10:00:00');
});

// --- Autorización por rol (RF-07, RF-23) ---

it('shows the attendances list to every role (RF-23)', function (string $state) {
    $this->actingAs(User::factory()->{$state}()->create())
        ->get('/admin/attendances')
        ->assertSuccessful();
})->with(['admin', 'receptionist', 'trainer']);

it('has no create or edit pages', function () {
    $attendance = Attendance::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    $this->get('/admin/attendances/create')->assertNotFound();
    $this->get("/admin/attendances/{$attendance->getKey()}/edit")->assertNotFound();
});

it('lists only the attendances of the assigned members for a trainer (RF-23)', function () {
    $trainer = User::factory()->trainer()->create();
    $mine = Attendance::factory()->for(Member::factory()->withTrainer($trainer))->create();
    $other = Attendance::factory()->for(Member::factory()->withTrainer())->create();
    $unassigned = Attendance::factory()->create();
    $this->actingAs($trainer);

    Livewire::test(ListAttendances::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$other, $unassigned]);
});

// --- Corregir una asistencia (RF-19) ---

it('lets an admin delete an attendance registered by mistake (RF-19)', function () {
    $attendance = Attendance::factory()->create();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ListAttendances::class)
        ->assertTableActionVisible('delete', $attendance)
        ->callTableAction('delete', $attendance);

    $this->assertDatabaseMissing('attendances', ['id' => $attendance->id]);
});

it('hides the delete action from receptionists and trainers (RF-19)', function (string $state) {
    $user = User::factory()->{$state}()->create();
    // Se asigna al usuario como entrenador del socio para que la fila también la vea el entrenador.
    $attendance = Attendance::factory()->for(Member::factory()->state(['trainer_id' => $user->id]))->create();
    $this->actingAs($user);

    Livewire::test(ListAttendances::class)
        ->assertCanSeeTableRecords([$attendance])
        ->assertTableActionHidden('delete', $attendance);
})->with(['receptionist', 'trainer']);

// --- Rango por defecto y filtros (RF-24, decisiones 1A y 2A) ---

it('opens with the current month as the default date range (RF-24)', function () {
    $inMonth = Attendance::factory()->create(['attended_on' => '2026-11-10']);
    $lastMonth = Attendance::factory()->create(['attended_on' => '2026-10-31']);
    $nextMonth = Attendance::factory()->create(['attended_on' => '2026-12-01']);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ListAttendances::class)
        ->assertCanSeeTableRecords([$inMonth])
        ->assertCanNotSeeTableRecords([$lastMonth, $nextMonth])
        ->filterTable('attended_between', ['from' => null, 'until' => null])
        ->assertCanSeeTableRecords([$inMonth, $lastMonth, $nextMonth]);
});

it('filters by an inclusive date range (RF-24)', function () {
    $before = Attendance::factory()->create(['attended_on' => '2026-11-04']);
    $first = Attendance::factory()->create(['attended_on' => '2026-11-05']);
    $last = Attendance::factory()->create(['attended_on' => '2026-11-10']);
    $after = Attendance::factory()->create(['attended_on' => '2026-11-11']);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ListAttendances::class)
        ->filterTable('attended_between', ['from' => '2026-11-05', 'until' => '2026-11-10'])
        ->assertCanSeeTableRecords([$first, $last])
        ->assertCanNotSeeTableRecords([$before, $after]);
});

it('filters by the trainer of the member (decision 2A)', function () {
    $trainer = User::factory()->trainer()->create();
    $mine = Attendance::factory()->for(Member::factory()->withTrainer($trainer))->create();
    $other = Attendance::factory()->for(Member::factory()->withTrainer())->create();
    $this->actingAs(User::factory()->receptionist()->create());

    Livewire::test(ListAttendances::class)
        ->filterTable('trainer', $trainer->id)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$other]);
});

it('searches by the name and the document of the member (decision 2A)', function () {
    $ana = Attendance::factory()->for(Member::factory()->state([
        'first_name' => 'Ana',
        'last_name' => 'Gómez',
        'document_number' => '1111111111',
    ]))->create();
    $luis = Attendance::factory()->for(Member::factory()->state([
        'first_name' => 'Luis',
        'last_name' => 'Pérez',
        'document_number' => '2222222222',
    ]))->create();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ListAttendances::class)
        ->searchTable('Gómez')
        ->assertCanSeeTableRecords([$ana])
        ->assertCanNotSeeTableRecords([$luis])
        ->searchTable('2222222222')
        ->assertCanSeeTableRecords([$luis])
        ->assertCanNotSeeTableRecords([$ana]);
});

it('keeps listing the attendances of a soft deleted member with the name (RF-19)', function () {
    $member = Member::factory()->create(['first_name' => 'Ana', 'last_name' => 'Gómez']);
    $attendance = Attendance::factory()->for($member)->create();
    $member->delete();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ListAttendances::class)
        ->assertCanSeeTableRecords([$attendance])
        ->assertSee('Ana Gómez');
});
