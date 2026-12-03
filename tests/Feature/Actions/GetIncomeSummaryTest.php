<?php

declare(strict_types=1);

use App\Actions\GetIncomeSummary;
use App\Enums\PaymentMethod;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Plan;

/** Pago de un plan; con $cancelled, de una membresía anulada. */
function incomePayment(Plan $plan, int $amount, PaymentMethod $method, bool $cancelled = false): Payment
{
    $membership = Membership::factory()->for($plan);

    if ($cancelled) {
        $membership = $membership->cancelled();
    }

    return Payment::factory()->create([
        'membership_id' => $membership,
        'amount' => $amount,
        'method' => $method,
    ]);
}

it('totals the income by plan and by method and leaves out cancelled memberships (RN-09)', function () {
    $monthly = Plan::factory()->create(['name' => 'Mensual']);
    $quarterly = Plan::factory()->create(['name' => 'Trimestral']);
    incomePayment($monthly, 80000, PaymentMethod::Cash);
    incomePayment($monthly, 80000, PaymentMethod::Transfer);
    incomePayment($quarterly, 200000, PaymentMethod::Card);
    // Una membresía anulada no cuenta como ingreso.
    incomePayment($monthly, 99999, PaymentMethod::Cash, cancelled: true);

    $summary = app(GetIncomeSummary::class)->handle(Payment::query());

    expect($summary->total)->toBe(360000.0)
        ->and($summary->paymentsCount)->toBe(3)
        ->and($summary->byPlan)->toBe(['Mensual' => 160000.0, 'Trimestral' => 200000.0])
        ->and($summary->byMethod)->toBe(['Efectivo' => 80000.0, 'Transferencia' => 80000.0, 'Tarjeta' => 200000.0]);
});

it('summarizes only the query it is given so it matches the list (DP-11)', function () {
    $monthly = Plan::factory()->create(['name' => 'Mensual']);
    incomePayment($monthly, 80000, PaymentMethod::Cash);
    incomePayment($monthly, 70000, PaymentMethod::Transfer);

    $summary = app(GetIncomeSummary::class)->handle(Payment::query()->where('method', 'cash'));

    expect($summary->total)->toBe(80000.0)
        ->and($summary->paymentsCount)->toBe(1)
        ->and($summary->byPlan)->toBe(['Mensual' => 80000.0])
        ->and($summary->byMethod)->toBe(['Efectivo' => 80000.0]);
});

it('returns zeros and empty breakdowns when there are no payments (RN-09)', function () {
    $summary = app(GetIncomeSummary::class)->handle(Payment::query());

    expect($summary->total)->toBe(0.0)
        ->and($summary->paymentsCount)->toBe(0)
        ->and($summary->byPlan)->toBe([])
        ->and($summary->byMethod)->toBe([]);
});

it('ignores the ordering of the given query (RN-09)', function () {
    incomePayment(Plan::factory()->create(['name' => 'Mensual']), 80000, PaymentMethod::Cash);

    $summary = app(GetIncomeSummary::class)->handle(Payment::query()->orderBy('paid_at', 'desc'));

    expect($summary->total)->toBe(80000.0)
        ->and($summary->byPlan)->toBe(['Mensual' => 80000.0]);
});
