@extends('reports.layout')

@section('content')
    <h2>Resumen</h2>
    <table class="summary">
        <tr>
            <th>Total de ingresos (COP)</th>
            <td class="num">$ {{ number_format($summary->total, 2, ',', '.') }}</td>
        </tr>
        <tr>
            <th>Pagos</th>
            <td class="num">{{ number_format($summary->paymentsCount, 0, ',', '.') }}</td>
        </tr>
    </table>

    <h2>Ingresos por plan</h2>
    <table class="summary">
        @forelse ($summary->byPlan as $plan => $total)
            <tr>
                <th>{{ $plan }}</th>
                <td class="num">$ {{ number_format($total, 2, ',', '.') }}</td>
            </tr>
        @empty
            <tr>
                <td>Sin pagos en el periodo.</td>
            </tr>
        @endforelse
    </table>

    <h2>Ingresos por método de pago</h2>
    <table class="summary">
        @forelse ($summary->byMethod as $method => $total)
            <tr>
                <th>{{ $method }}</th>
                <td class="num">$ {{ number_format($total, 2, ',', '.') }}</td>
            </tr>
        @empty
            <tr>
                <td>Sin pagos en el periodo.</td>
            </tr>
        @endforelse
    </table>

    <h2>Pagos</h2>
    <table>
        <thead>
            <tr>
                <th>Fecha de pago</th>
                <th>Socio</th>
                <th>Plan</th>
                <th>Método</th>
                <th class="num">Valor (COP)</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($payments as $payment)
                <tr>
                    <td>{{ $payment->paid_at->format('d/m/Y H:i') }}</td>
                    <td>{{ $payment->membership->member->full_name }}</td>
                    <td>{{ $payment->membership->plan->name }}</td>
                    <td>{{ $payment->method->getLabel() }}</td>
                    <td class="num">{{ number_format((float) $payment->amount, 2, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5">No hay pagos en el periodo.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endsection
