<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @@page {
            margin: 28px 32px;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 10px;
            color: #1f2937;
        }

        h1 {
            font-size: 16px;
            margin: 0 0 4px 0;
        }

        h2 {
            font-size: 12px;
            margin: 16px 0 6px 0;
        }

        p {
            margin: 0 0 8px 0;
        }

        .muted {
            color: #6b7280;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }

        th,
        td {
            border: 1px solid #d1d5db;
            padding: 4px 6px;
            text-align: left;
        }

        th {
            background-color: #f3f4f6;
        }

        .num {
            text-align: right;
        }

        .summary {
            width: 60%;
        }

        .summary th {
            width: 55%;
        }
    </style>
</head>

<body>
    <h1>{{ $title }}</h1>
    <p class="muted">
        {{ $period }} · Generado el {{ $generatedAt->format('d/m/Y H:i') }} por {{ $generatedBy }}
    </p>

    @yield('content')
</body>

</html>
