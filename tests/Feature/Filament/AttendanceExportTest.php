<?php

declare(strict_types=1);

use App\Filament\Exports\AttendanceExporter;
use App\Filament\Resources\Attendances\Pages\ListAttendances;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\User;
use Filament\Actions\ExportAction;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Livewire;

beforeEach(function () {
    // Los componentes Livewire no pasan por el middleware del panel,
    // así que se indica manualmente cuál es el panel actual.
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    // Fecha fija: hoy = 24/11/2026 10:00 (America/Bogota).
    $this->travelTo('2026-11-24 10:00:00');
});

// --- La exportación respeta el listado (RF-24, DP-11) ---

it('exports the list with its active filters, not the whole table (RF-24, DP-11)', function () {
    $inMonth = Attendance::factory()->count(2)->create(['attended_on' => '2026-11-10']);
    Attendance::factory()->create(['attended_on' => '2026-10-31']);
    $fake = ExportAction::fake();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ListAttendances::class)->callTableAction('export');

    $expected = $inMonth->pluck('id')->sort()->values()->all();

    $fake->assertDispatched(
        AttendanceExporter::class,
        fn ($export, Builder $query): bool => $query->pluck('id')->sort()->values()->all() === $expected,
    );
});

it('does not offer the export to receptionists nor trainers (RF-24)', function (string $state) {
    $user = User::factory()->{$state}()->create();
    // Se asigna al usuario como entrenador del socio para que el entrenador también vea la fila.
    Attendance::factory()->for(Member::factory()->state(['trainer_id' => $user->id]))->create();
    $this->actingAs($user);

    Livewire::test(ListAttendances::class)->assertTableActionHidden('export');
})->with(['receptionist', 'trainer']);

// --- Contenido del archivo (RF-24, RNF-11) ---

it('writes the columns of the list in each row (RF-24)', function () {
    $attendance = Attendance::factory()
        ->for(Member::factory()->state([
            'first_name' => 'Ana',
            'last_name' => 'Gómez',
            'document_number' => '1234567890',
        ]))
        ->create(['attended_on' => '2026-11-24', 'checked_in_at' => '2026-11-24 08:15:00']);

    $row = array_values(AttendanceExporter::test()->export($attendance));

    expect($row[0])->toBe('24/11/2026')
        ->and($row[1])->toBe('08:15')
        ->and($row[2])->toBe('Ana Gómez')
        ->and($row[3])->toBe('CC 1234567890')
        ->and($row[4])->toBe('Sin asignar')
        ->and($row[5])->toBe($attendance->checkedInBy->name);
});

it('neutralizes formulas in the free text of the file (RNF-11)', function () {
    $attendance = Attendance::factory()
        ->for(Member::factory()->state(['first_name' => '=1+1', 'last_name' => 'Pérez']))
        ->create();

    $row = array_values(AttendanceExporter::test()->export($attendance));

    expect($row[2])->not->toStartWith('=')
        ->and($row[2])->toContain('=1+1');
});
