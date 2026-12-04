<?php

declare(strict_types=1);

use App\Actions\GenerateIncomePdf;
use App\Actions\RenderReportPdf;
use App\Enums\PaymentMethod;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Plan;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

// Fecha fija: hoy = 24/11/2026 10:00 (America/Bogota).
beforeEach(function () {
    $this->travelTo('2026-11-24 10:00:00');
});

/** Pago de un plan en una fecha; con $cancelled, de una membresía anulada. */
function reportPayment(Plan $plan, int $amount, PaymentMethod $method, string $paidAt, bool $cancelled = false): Payment
{
    $membership = Membership::factory()->for($plan);

    if ($cancelled) {
        $membership = $membership->cancelled();
    }

    return Payment::factory()->create([
        'membership_id' => $membership,
        'amount' => $amount,
        'method' => $method,
        'paid_at' => $paidAt,
    ]);
}

it('returns the bytes of a PDF (RF-25)', function () {
    reportPayment(Plan::factory()->create(), 80000, PaymentMethod::Cash, '2026-11-05 09:00:00');

    $pdf = app(GenerateIncomePdf::class)->handle(
        Payment::query(),
        Carbon::parse('2026-11-01'),
        Carbon::parse('2026-11-30'),
        'Administrador',
    );

    expect(substr($pdf, 0, 5))->toBe('%PDF-');
});

it('lists and summarizes the same payments and leaves out cancelled memberships (DP-11, RN-09)', function () {
    $monthly = Plan::factory()->create(['name' => 'Mensual']);
    $cash = reportPayment($monthly, 80000, PaymentMethod::Cash, '2026-11-05 09:00:00');
    $transfer = reportPayment($monthly, 70000, PaymentMethod::Transfer, '2026-11-10 09:00:00');
    reportPayment($monthly, 99999, PaymentMethod::Cash, '2026-11-12 09:00:00', cancelled: true);
    reportPayment($monthly, 50000, PaymentMethod::Cash, '2026-10-31 23:59:59');

    $data = app(GenerateIncomePdf::class)->data(
        Payment::query(),
        Carbon::parse('2026-11-01'),
        Carbon::parse('2026-11-30'),
        'Administrador',
    );

    expect($data['payments']->pluck('id')->all())->toBe([$cash->id, $transfer->id])
        ->and($data['summary']->total)->toBe(150000.0)
        ->and($data['summary']->paymentsCount)->toBe(2)
        ->and($data['summary']->byPlan)->toBe(['Mensual' => 150000.0])
        ->and($data['summary']->byMethod)->toBe(['Efectivo' => 80000.0, 'Transferencia' => 70000.0]);
});

it('accepts an open range and says so in the period (RF-25)', function () {
    reportPayment(Plan::factory()->create(), 80000, PaymentMethod::Cash, '2026-10-05 09:00:00');
    reportPayment(Plan::factory()->create(), 70000, PaymentMethod::Cash, '2026-11-05 09:00:00');

    $data = app(GenerateIncomePdf::class)->data(Payment::query(), null, null, 'Administrador');

    expect($data['period'])->toBe('Todas las fechas')
        ->and($data['payments'])->toHaveCount(2)
        ->and($data['summary']->total)->toBe(150000.0);
});

it('rejects a report above the row limit but accepts exactly the limit (decision A)', function () {
    config(['memberfit.report_pdf_max_rows' => 2]);
    $plan = Plan::factory()->create();
    reportPayment($plan, 80000, PaymentMethod::Cash, '2026-11-05 09:00:00');
    reportPayment($plan, 80000, PaymentMethod::Cash, '2026-11-06 09:00:00');

    $action = app(GenerateIncomePdf::class);

    expect($action->data(Payment::query(), null, null, 'Administrador')['payments'])->toHaveCount(2);

    reportPayment($plan, 80000, PaymentMethod::Cash, '2026-11-07 09:00:00');

    expect(fn () => $action->data(Payment::query(), null, null, 'Administrador'))
        ->toThrow(ValidationException::class);
});

it('escapes hostile text in the report (RNF-11)', function () {
    $plan = Plan::factory()->create(['name' => '<img src="http://example.com/x.png">']);
    $payment = reportPayment($plan, 80000, PaymentMethod::Cash, '2026-11-05 09:00:00');
    $payment->membership->member->update(['first_name' => '<script>alert(1)</script>', 'last_name' => '=1+1']);

    $data = app(GenerateIncomePdf::class)->data(Payment::query(), null, null, 'Administrador');

    $html = view('reports.income', $data)->render();

    expect($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->and($html)->not->toContain('<script>alert(1)')
        ->and($html)->toContain('&lt;img src=')
        ->and($html)->not->toContain('<img src=');
});

it('keeps Dompdf closed to remote resources, embedded PHP and embedded JavaScript (security)', function () {
    expect(RenderReportPdf::OPTIONS)->toMatchArray([
        'enable_remote' => false,
        'enable_php' => false,
        'enable_javascript' => false,
    ]);
});

it('applies the closed options to the Dompdf document, not only declares them (security)', function () {
    $data = app(GenerateIncomePdf::class)->data(Payment::query(), null, null, 'Administrador');

    $options = app(RenderReportPdf::class)->make('reports.income', $data)->getDomPDF()->getOptions();

    expect($options->getIsRemoteEnabled())->toBeFalse()
        ->and($options->getIsPhpEnabled())->toBeFalse()
        ->and($options->getIsJavascriptEnabled())->toBeFalse();
});
