<?php

declare(strict_types=1);

use App\Enums\PaymentMethod;
use App\Filament\Resources\Attendances\Pages\ListAttendances;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\Payment;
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

// --- Asistencias (RF-24) ---

it('downloads the attendance PDF for the default month (RF-24)', function () {
    Attendance::factory()->create(['attended_on' => '2026-11-10']);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ListAttendances::class)
        ->callTableAction('exportPdf')
        ->assertFileDownloaded('asistencias-2026-11-24.pdf');
});

it('uses the date range the list has, not the whole table (RF-24, DP-11)', function () {
    // Con un máximo de 1 fila, solo se genera el PDF si el rango recorta la consulta.
    config(['memberfit.report_pdf_max_rows' => 1]);
    Attendance::factory()->create(['attended_on' => '2026-11-10']);
    Attendance::factory()->create(['attended_on' => '2026-10-31']);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ListAttendances::class)
        ->callTableAction('exportPdf')
        ->assertFileDownloaded('asistencias-2026-11-24.pdf');
});

it('uses the other filters of the list too (RF-24, DP-11)', function () {
    config(['memberfit.report_pdf_max_rows' => 1]);
    $trainer = User::factory()->trainer()->create();
    Attendance::factory()->for(Member::factory()->withTrainer($trainer))->create(['attended_on' => '2026-11-10']);
    Attendance::factory()->create(['attended_on' => '2026-11-10']);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ListAttendances::class)
        ->filterTable('trainer', $trainer->id)
        ->callTableAction('exportPdf')
        ->assertFileDownloaded('asistencias-2026-11-24.pdf');
});

it('asks for the whole range instead of downloading (RN-10)', function () {
    Attendance::factory()->create(['attended_on' => '2026-11-10']);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ListAttendances::class)
        ->filterTable('attended_between', ['from' => null, 'until' => '2026-11-30'])
        ->callTableAction('exportPdf')
        ->assertNotified('No se pudo generar el PDF');
});

it('refuses a report above the row limit (decision A)', function () {
    config(['memberfit.report_pdf_max_rows' => 1]);
    Attendance::factory()->count(2)->create(['attended_on' => '2026-11-10']);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ListAttendances::class)
        ->callTableAction('exportPdf')
        ->assertNotified('No se pudo generar el PDF');
});

it('hides the PDF export from receptionists and trainers (RF-24)', function (string $state) {
    $user = User::factory()->{$state}()->create();
    // Se asigna al usuario como entrenador del socio para que el entrenador también vea la fila.
    Attendance::factory()->for(Member::factory()->state(['trainer_id' => $user->id]))->create();
    $this->actingAs($user);

    Livewire::test(ListAttendances::class)->assertTableActionHidden('exportPdf');
})->with(['receptionist', 'trainer']);

// --- Pagos (RF-25) ---

it('downloads the income PDF for the default month (RF-25)', function () {
    Payment::factory()->create(['paid_at' => '2026-11-10 09:00:00']);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ListPayments::class)
        ->callTableAction('exportPdf')
        ->assertFileDownloaded('pagos-2026-11-24.pdf');
});

it('uses the date range the payments list has (RF-25, DP-11)', function () {
    config(['memberfit.report_pdf_max_rows' => 1]);
    Payment::factory()->create(['paid_at' => '2026-11-10 09:00:00']);
    Payment::factory()->create(['paid_at' => '2026-10-31 23:59:59']);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ListPayments::class)
        ->callTableAction('exportPdf')
        ->assertFileDownloaded('pagos-2026-11-24.pdf');
});

it('uses the other filters of the payments list too (RF-25, DP-11)', function () {
    config(['memberfit.report_pdf_max_rows' => 1]);
    Payment::factory()->create(['paid_at' => '2026-11-10 09:00:00', 'method' => PaymentMethod::Cash]);
    Payment::factory()->create(['paid_at' => '2026-11-11 09:00:00', 'method' => PaymentMethod::Transfer]);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ListPayments::class)
        ->filterTable('method', PaymentMethod::Cash)
        ->callTableAction('exportPdf')
        ->assertFileDownloaded('pagos-2026-11-24.pdf');
});

it('accepts an open range for the income PDF (RF-25)', function () {
    Payment::factory()->create(['paid_at' => '2026-10-10 09:00:00']);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ListPayments::class)
        ->filterTable('paid_between', ['from' => null, 'until' => null])
        ->callTableAction('exportPdf')
        ->assertFileDownloaded('pagos-2026-11-24.pdf');
});

it('refuses an income report above the row limit (decision A)', function () {
    config(['memberfit.report_pdf_max_rows' => 1]);
    Payment::factory()->count(2)->create(['paid_at' => '2026-11-10 09:00:00']);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ListPayments::class)
        ->callTableAction('exportPdf')
        ->assertNotified('No se pudo generar el PDF');
});
