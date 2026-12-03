<?php

declare(strict_types=1);

use App\Actions\GenerateAttendancePdf;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

// Fecha fija: hoy = 24/11/2026 10:00 (America/Bogota).
beforeEach(function () {
    $this->travelTo('2026-11-24 10:00:00');
});

it('returns the bytes of a PDF for a valid range (RF-24)', function () {
    Attendance::factory()->create(['attended_on' => '2026-11-10']);

    $pdf = app(GenerateAttendancePdf::class)->handle(
        Attendance::query(),
        Carbon::parse('2026-11-01'),
        Carbon::parse('2026-11-30'),
        'Administrador',
    );

    expect(substr($pdf, 0, 5))->toBe('%PDF-');
});

it('requires both dates of the range (RN-10)', function (?string $from, ?string $until) {
    expect(fn () => app(GenerateAttendancePdf::class)->data(
        Attendance::query(),
        $from === null ? null : Carbon::parse($from),
        $until === null ? null : Carbon::parse($until),
        'Administrador',
    ))->toThrow(ValidationException::class);
})->with([
    'no start date' => [null, '2026-11-30'],
    'no end date' => ['2026-11-01', null],
]);

it('rejects a start date later than the end date (RN-10)', function () {
    expect(fn () => app(GenerateAttendancePdf::class)->data(
        Attendance::query(),
        Carbon::parse('2026-11-30'),
        Carbon::parse('2026-11-01'),
        'Administrador',
    ))->toThrow(ValidationException::class);
});

it('rejects a report above the row limit but accepts exactly the limit (decision A)', function () {
    config(['memberfit.report_pdf_max_rows' => 2]);
    Attendance::factory()->count(2)->create(['attended_on' => '2026-11-10']);

    $action = app(GenerateAttendancePdf::class);
    $from = Carbon::parse('2026-11-01');
    $until = Carbon::parse('2026-11-30');

    expect($action->data(Attendance::query(), $from, $until, 'Administrador')['attendances'])->toHaveCount(2);

    Attendance::factory()->create(['attended_on' => '2026-11-11']);

    expect(fn () => $action->data(Attendance::query(), $from, $until, 'Administrador'))
        ->toThrow(ValidationException::class);
});

it('lists and summarizes the same attendances, in order (DP-11, RN-10)', function () {
    $trainer = User::factory()->trainer()->create();
    $mine = Member::factory()->withTrainer($trainer)->create();
    $second = Attendance::factory()->for($mine)->create(['attended_on' => '2026-11-03']);
    $first = Attendance::factory()->for($mine)->create(['attended_on' => '2026-11-02']);
    // Otro entrenador y otro mes: no entran en el reporte.
    Attendance::factory()->create(['attended_on' => '2026-11-02']);
    Attendance::factory()->for($mine)->create(['attended_on' => '2026-12-01']);

    $query = Attendance::query()->whereHas('member', fn ($member) => $member->where('trainer_id', $trainer->id));

    $data = app(GenerateAttendancePdf::class)->data(
        $query,
        Carbon::parse('2026-11-01'),
        Carbon::parse('2026-11-10'),
        'Administrador',
    );

    expect($data['attendances']->pluck('id')->all())->toBe([$first->id, $second->id])
        ->and($data['metrics']->total)->toBe(2)
        ->and($data['metrics']->uniqueMembers)->toBe(1)
        ->and($data['metrics']->dailyAverage)->toBe(0.2)
        ->and($data['period'])->toBe('Del 01/11/2026 al 10/11/2026');
});

it('escapes hostile text in the report (RNF-11)', function () {
    Attendance::factory()
        ->for(Member::factory()->state(['first_name' => '<script>alert(1)</script>', 'last_name' => '=1+1']))
        ->create(['attended_on' => '2026-11-10']);

    $data = app(GenerateAttendancePdf::class)->data(
        Attendance::query(),
        Carbon::parse('2026-11-01'),
        Carbon::parse('2026-11-30'),
        '<b>Administrador</b>',
    );

    $html = view('reports.attendance', $data)->render();

    expect($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->and($html)->not->toContain('<script>alert(1)')
        ->and($html)->toContain('&lt;b&gt;Administrador&lt;/b&gt;');
});
