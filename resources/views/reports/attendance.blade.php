@extends('reports.layout')

@section('content')
    <h2>Resumen</h2>
    <table class="summary">
        <tr>
            <th>Total de asistencias</th>
            <td class="num">{{ number_format($metrics->total, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <th>Socios únicos</th>
            <td class="num">{{ number_format($metrics->uniqueMembers, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <th>Promedio diario</th>
            <td class="num">{{ number_format($metrics->dailyAverage, 2, ',', '.') }}</td>
        </tr>
    </table>

    <h2>Asistencias</h2>
    <table>
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Hora</th>
                <th>Socio</th>
                <th>Documento</th>
                <th>Entrenador</th>
                <th>Registrado por</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($attendances as $attendance)
                <tr>
                    <td>{{ $attendance->attended_on->format('d/m/Y') }}</td>
                    <td>{{ $attendance->checked_in_at->format('H:i') }}</td>
                    <td>{{ $attendance->member->full_name }}</td>
                    <td>{{ $attendance->member->document_type->value }} {{ $attendance->member->document_number }}</td>
                    <td>{{ $attendance->member->trainer?->name ?? 'Sin asignar' }}</td>
                    <td>{{ $attendance->checkedInBy->name }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6">No hay asistencias en el rango.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endsection
