<?php

declare(strict_types=1);

use App\Actions\GetAttendanceByDay;
use App\Actions\GetIncomeByMonth;
use App\Models\Attendance;
use App\Models\Membership;
use App\Models\Payment;

// Fecha fija: hoy = 24/11/2026 10:00 (America/Bogota).
beforeEach(function () {
    $this->travelTo('2026-11-24 10:00:00');
});

it('returns the attendances of the last 30 days with zeros where there are none (RF-22)', function () {
    Attendance::factory()->count(2)->create(['attended_on' => '2026-11-24']);
    Attendance::factory()->create(['attended_on' => '2026-11-19']);
    // Primer día del rango (hoy - 29) incluido; el anterior, excluido.
    Attendance::factory()->create(['attended_on' => '2026-10-26']);
    Attendance::factory()->create(['attended_on' => '2026-10-25']);

    $series = app(GetAttendanceByDay::class)->handle(30);

    expect($series)->toHaveCount(30)
        ->and(array_key_first($series))->toBe('2026-10-26')
        ->and(array_key_last($series))->toBe('2026-11-24')
        ->and($series['2026-11-24'])->toBe(2)
        ->and($series['2026-11-19'])->toBe(1)
        ->and($series['2026-10-26'])->toBe(1)
        ->and($series['2026-11-01'])->toBe(0)
        ->and(array_sum($series))->toBe(4);
});

it('returns the income of the last 6 months with zeros where there are none (RF-22, RN-09)', function () {
    Payment::factory()->create(['amount' => 80000, 'paid_at' => '2026-11-05 09:00:00']);
    Payment::factory()->create(['amount' => 20000, 'paid_at' => '2026-11-24 09:00:00']);
    Payment::factory()->create(['amount' => 50000, 'paid_at' => '2026-10-31 23:59:59']);
    // Primer instante del rango incluido; el instante anterior, excluido.
    Payment::factory()->create(['amount' => 30000, 'paid_at' => '2026-06-01 00:00:00']);
    Payment::factory()->create(['amount' => 99999, 'paid_at' => '2026-05-31 23:59:59']);
    // Una membresía anulada no cuenta como ingreso.
    Payment::factory()->create([
        'amount' => 77777,
        'paid_at' => '2026-11-10 09:00:00',
        'membership_id' => Membership::factory()->cancelled(),
    ]);

    $series = app(GetIncomeByMonth::class)->handle(6);

    expect($series)->toHaveCount(6)
        ->and(array_key_first($series))->toBe('2026-06')
        ->and(array_key_last($series))->toBe('2026-11')
        ->and($series['2026-11'])->toBe(100000.0)
        ->and($series['2026-10'])->toBe(50000.0)
        ->and($series['2026-09'])->toBe(0.0)
        ->and($series['2026-06'])->toBe(30000.0);
});
