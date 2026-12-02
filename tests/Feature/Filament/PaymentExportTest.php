<?php

declare(strict_types=1);

use App\Enums\PaymentMethod;
use App\Filament\Exports\PaymentExporter;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Plan;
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

// --- La exportación respeta el listado y excluye lo anulado (RF-25, RN-09, DP-11) ---

it('exports only the counted payments of the default month (RF-25, RN-09)', function () {
    $cash = Payment::factory()->create(['paid_at' => '2026-11-05 09:00:00', 'method' => PaymentMethod::Cash]);
    $transfer = Payment::factory()->create(['paid_at' => '2026-11-10 09:00:00', 'method' => PaymentMethod::Transfer]);
    // Una membresía anulada y otro mes: no deben salir en el archivo.
    Payment::factory()->create([
        'paid_at' => '2026-11-12 09:00:00',
        'membership_id' => Membership::factory()->cancelled(),
    ]);
    Payment::factory()->create(['paid_at' => '2026-10-31 23:59:59']);
    $fake = ExportAction::fake();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ListPayments::class)->callTableAction('export');

    $expected = collect([$cash, $transfer])->pluck('id')->sort()->values()->all();

    $fake->assertDispatched(
        PaymentExporter::class,
        fn ($export, Builder $query): bool => $query->pluck('id')->sort()->values()->all() === $expected,
    );
});

it('exports only what the active filters leave (RF-25, DP-11)', function () {
    $cash = Payment::factory()->create(['paid_at' => '2026-11-05 09:00:00', 'method' => PaymentMethod::Cash]);
    Payment::factory()->create(['paid_at' => '2026-11-10 09:00:00', 'method' => PaymentMethod::Transfer]);
    $fake = ExportAction::fake();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ListPayments::class)
        ->filterTable('method', PaymentMethod::Cash)
        ->callTableAction('export');

    $fake->assertDispatched(
        PaymentExporter::class,
        fn ($export, Builder $query): bool => $query->pluck('id')->all() === [$cash->id],
    );
});

// --- Contenido del archivo (RF-25, RNF-11) ---

it('writes the columns of the list in each row (RF-25)', function () {
    $payment = Payment::factory()->create([
        'amount' => 80000,
        'method' => PaymentMethod::Transfer,
        'paid_at' => '2026-11-05 09:30:00',
        'membership_id' => Membership::factory()
            ->for(Member::factory()->state(['first_name' => 'Ana', 'last_name' => 'Gómez']))
            ->for(Plan::factory()->state(['name' => 'Mensual'])),
    ]);

    $row = array_values(PaymentExporter::test()->export($payment));

    expect($row[0])->toBe('05/11/2026 09:30')
        ->and($row[1])->toBe('Ana Gómez')
        ->and($row[2])->toBe('Mensual')
        ->and($row[3])->toBe('Transferencia')
        ->and($row[4])->toBe('80000.00');
});

it('neutralizes formulas in the free text of the file (RNF-11)', function () {
    $payment = Payment::factory()->create([
        'membership_id' => Membership::factory()
            ->for(Member::factory()->state(['first_name' => '@SUM(1)', 'last_name' => 'Pérez']))
            ->for(Plan::factory()->state(['name' => '=Plan'])),
    ]);

    $row = array_values(PaymentExporter::test()->export($payment));

    expect($row[1])->not->toStartWith('@')
        ->and($row[1])->toContain('@SUM(1)')
        ->and($row[2])->not->toStartWith('=')
        ->and($row[2])->toContain('=Plan');
});
