<?php

declare(strict_types=1);

use App\Models\Attendance;
use App\Models\Member;
use App\Models\User;

it('lets admins check in, view and delete attendances but never edit them (RF-19)', function () {
    $admin = User::factory()->admin()->create();
    $attendance = Attendance::factory()->create();

    expect($admin->can('viewAny', Attendance::class))->toBeTrue()
        ->and($admin->can('view', $attendance))->toBeTrue()
        ->and($admin->can('create', Attendance::class))->toBeTrue()
        ->and($admin->can('delete', $attendance))->toBeTrue()
        ->and($admin->can('update', $attendance))->toBeFalse()
        ->and($admin->can('restore', $attendance))->toBeFalse()
        ->and($admin->can('forceDelete', $attendance))->toBeFalse();
});

it('lets receptionists check in and view but not correct attendances (RF-19)', function () {
    $receptionist = User::factory()->receptionist()->create();
    $attendance = Attendance::factory()->create();

    expect($receptionist->can('viewAny', Attendance::class))->toBeTrue()
        ->and($receptionist->can('view', $attendance))->toBeTrue()
        ->and($receptionist->can('create', Attendance::class))->toBeTrue()
        ->and($receptionist->can('update', $attendance))->toBeFalse()
        ->and($receptionist->can('delete', $attendance))->toBeFalse()
        ->and($receptionist->can('restore', $attendance))->toBeFalse()
        ->and($receptionist->can('forceDelete', $attendance))->toBeFalse();
});

it('lets trainers only view attendances of their assigned members (RF-23)', function () {
    $trainer = User::factory()->trainer()->create();
    $assigned = Attendance::factory()->for(Member::factory()->withTrainer($trainer))->create();
    $other = Attendance::factory()->for(Member::factory()->withTrainer())->create();
    $unassigned = Attendance::factory()->create();

    expect($trainer->can('viewAny', Attendance::class))->toBeTrue()
        ->and($trainer->can('view', $assigned))->toBeTrue()
        ->and($trainer->can('view', $other))->toBeFalse()
        ->and($trainer->can('view', $unassigned))->toBeFalse()
        ->and($trainer->can('create', Attendance::class))->toBeFalse()
        ->and($trainer->can('update', $assigned))->toBeFalse()
        ->and($trainer->can('delete', $assigned))->toBeFalse();
});

it('scopes the attendance list by role with visibleTo (RF-23)', function () {
    $trainer = User::factory()->trainer()->create();
    $assigned = Attendance::factory()->for(Member::factory()->withTrainer($trainer))->create();
    Attendance::factory()->for(Member::factory()->withTrainer())->create();
    Attendance::factory()->create();

    $admin = User::factory()->admin()->create();
    $receptionist = User::factory()->receptionist()->create();

    expect(Attendance::query()->visibleTo($trainer)->pluck('id')->all())->toBe([$assigned->id])
        ->and(Attendance::query()->visibleTo($admin)->count())->toBe(3)
        ->and(Attendance::query()->visibleTo($receptionist)->count())->toBe(3);
});

it('lets only admins export the attendances list (RF-24)', function (string $state, bool $allowed) {
    $user = User::factory()->{$state}()->create();

    expect($user->can('export', Attendance::class))->toBe($allowed);
})->with([
    'admin' => ['admin', true],
    'receptionist' => ['receptionist', false],
    'trainer' => ['trainer', false],
]);
