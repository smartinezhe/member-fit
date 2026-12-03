<?php

declare(strict_types=1);

use App\Actions\GetAttendanceMetrics;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\User;
use App\Support\AttendanceMetrics;
use Illuminate\Support\Carbon;

// Fecha fija: hoy = 24/11/2026 10:00 (America/Bogota).
beforeEach(function () {
    $this->travelTo('2026-11-24 10:00:00');
});

function attendanceMetrics(string $from, string $until): AttendanceMetrics
{
    return app(GetAttendanceMetrics::class)->handle(Carbon::parse($from), Carbon::parse($until));
}

it('counts the total, the unique members and the daily average of a past range (RN-10)', function () {
    $ana = Member::factory()->create();
    $luis = Member::factory()->create();

    // Dentro del rango 01/11 al 10/11 (10 días): 4 asistencias de 2 socios.
    Attendance::factory()->for($ana)->create(['attended_on' => '2026-11-01']);
    Attendance::factory()->for($ana)->create(['attended_on' => '2026-11-05']);
    Attendance::factory()->for($ana)->create(['attended_on' => '2026-11-10']);
    Attendance::factory()->for($luis)->create(['attended_on' => '2026-11-10']);
    // Fuera del rango, un día antes y un día después.
    Attendance::factory()->for($ana)->create(['attended_on' => '2026-10-31']);
    Attendance::factory()->for($luis)->create(['attended_on' => '2026-11-11']);

    $metrics = attendanceMetrics('2026-11-01', '2026-11-10');

    expect($metrics->total)->toBe(4)
        ->and($metrics->uniqueMembers)->toBe(2)
        ->and($metrics->dailyAverage)->toBe(0.4);
});

it('counts the days only up to today when the range includes future dates (RN-10)', function () {
    Attendance::factory()->count(2)->create(['attended_on' => '2026-11-20']);
    Attendance::factory()->count(3)->create(['attended_on' => '2026-11-24']);

    // Del 20/11 al 30/11, pero solo se cuentan los días hasta hoy: 20, 21, 22, 23 y 24.
    $metrics = attendanceMetrics('2026-11-20', '2026-11-30');

    expect($metrics->total)->toBe(5)
        ->and($metrics->uniqueMembers)->toBe(5)
        ->and($metrics->dailyAverage)->toBe(1.0);
});

it('returns a zero average for a range that is entirely in the future (RN-10)', function () {
    $metrics = attendanceMetrics('2026-11-25', '2026-11-30');

    expect($metrics->total)->toBe(0)
        ->and($metrics->uniqueMembers)->toBe(0)
        ->and($metrics->dailyAverage)->toBe(0.0);
});

it('handles a single day range (RN-10)', function () {
    Attendance::factory()->count(3)->create(['attended_on' => '2026-11-24']);

    $metrics = attendanceMetrics('2026-11-24', '2026-11-24');

    expect($metrics->total)->toBe(3)
        ->and($metrics->dailyAverage)->toBe(3.0);
});

it('treats an inverted range as empty (RN-10)', function () {
    Attendance::factory()->create(['attended_on' => '2026-11-10']);

    $metrics = attendanceMetrics('2026-11-30', '2026-11-01');

    expect($metrics->total)->toBe(0)
        ->and($metrics->uniqueMembers)->toBe(0)
        ->and($metrics->dailyAverage)->toBe(0.0);
});

it('computes the metrics over the given query instead of every attendance (RN-10)', function () {
    $trainer = User::factory()->trainer()->create();
    $mine = Member::factory()->withTrainer($trainer)->create();
    Attendance::factory()->for($mine)->create(['attended_on' => '2026-11-02']);
    Attendance::factory()->for($mine)->create(['attended_on' => '2026-11-03']);
    Attendance::factory()->create(['attended_on' => '2026-11-02']);

    $query = Attendance::query()->whereHas('member', fn ($member) => $member->where('trainer_id', $trainer->id));

    $metrics = app(GetAttendanceMetrics::class)->handle(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-10'), $query);

    expect($metrics->total)->toBe(2)
        ->and($metrics->uniqueMembers)->toBe(1)
        ->and($metrics->dailyAverage)->toBe(0.2);
});

it('ignores the ordering of the given query (RN-10)', function () {
    Attendance::factory()->count(3)->create(['attended_on' => '2026-11-05']);

    $query = Attendance::query()->orderBy('checked_in_at', 'desc');

    $metrics = app(GetAttendanceMetrics::class)->handle(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-10'), $query);

    expect($metrics->total)->toBe(3)
        ->and($metrics->uniqueMembers)->toBe(3);
});
