<?php

declare(strict_types=1);

use App\Models\Attendance;
use App\Models\Member;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;

it('links an attendance to its member and the user who checked in', function () {
    $attendance = Attendance::factory()->create();

    expect($attendance->member)->toBeInstanceOf(Member::class)
        ->and($attendance->checkedInBy)->not->toBeNull();
});

it('lists the attendances of a member', function () {
    $member = Member::factory()->create();
    Attendance::factory()->for($member)->create(['attended_on' => '2026-11-24']);
    Attendance::factory()->for($member)->create(['attended_on' => '2026-11-25']);

    expect($member->attendances)->toHaveCount(2);
});

it('rejects a second attendance for the same member on the same day (RN-06)', function () {
    $member = Member::factory()->create();
    Attendance::factory()->for($member)->create(['attended_on' => '2026-11-24']);

    expect(fn () => Attendance::factory()->for($member)->create(['attended_on' => '2026-11-24']))
        ->toThrow(QueryException::class);
});

it('allows the same member on different days and different members on the same day (RN-06)', function () {
    $member = Member::factory()->create();
    Attendance::factory()->for($member)->create(['attended_on' => '2026-11-24']);

    $nextDay = Attendance::factory()->for($member)->create(['attended_on' => '2026-11-25']);
    $otherMember = Attendance::factory()->create(['attended_on' => '2026-11-24']);

    expect($nextDay->exists)->toBeTrue()
        ->and($otherMember->exists)->toBeTrue();
});

it('casts the day to a date and the time to a datetime', function () {
    $attendance = Attendance::factory()->create([
        'attended_on' => '2026-11-24',
        'checked_in_at' => '2026-11-24 08:15:00',
    ]);

    $fresh = $attendance->fresh();

    expect($fresh->attended_on->toDateString())->toBe('2026-11-24')
        ->and($fresh->checked_in_at->toDateTimeString())->toBe('2026-11-24 08:15:00');
});

it('filters attendances by an inclusive day range with open ends (RN-10)', function () {
    $before = Attendance::factory()->create(['attended_on' => '2026-10-31']);
    $first = Attendance::factory()->create(['attended_on' => '2026-11-01']);
    $last = Attendance::factory()->create(['attended_on' => '2026-11-30']);
    $after = Attendance::factory()->create(['attended_on' => '2026-12-01']);

    $inRange = Attendance::query()
        ->attendedBetween(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'))
        ->orderBy('id')
        ->pluck('id')
        ->all();

    expect($inRange)->toBe([$first->id, $last->id])
        ->and($inRange)->not->toContain($before->id, $after->id);
});

it('leaves the attendance range open on the side without a limit (RN-10)', function () {
    $october = Attendance::factory()->create(['attended_on' => '2026-10-15']);
    $november = Attendance::factory()->create(['attended_on' => '2026-11-15']);

    expect(Attendance::query()->attendedBetween(null, null)->count())->toBe(2)
        ->and(Attendance::query()->attendedBetween(Carbon::parse('2026-11-01'), null)->pluck('id')->all())->toBe([$november->id])
        ->and(Attendance::query()->attendedBetween(null, Carbon::parse('2026-10-31'))->pluck('id')->all())->toBe([$october->id]);
});

it('keeps resolving the member after it is soft deleted (RN-11)', function () {
    $attendance = Attendance::factory()->create();
    $attendance->member->delete();

    expect($attendance->fresh()->member)->not->toBeNull();
});
