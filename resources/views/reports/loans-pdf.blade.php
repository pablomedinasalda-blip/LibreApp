<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de préstamos - LibreApp</title>

    <style>
        @page {
            margin: 25px;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9px;
            color: #263238;
        }

        h1 {
            text-align: center;
            font-size: 19px;
            margin-bottom: 5px;
            color: #17365d;
        }

        .subtitle {
            text-align: center;
            color: #666;
            margin-bottom: 20px;
        }

        h2 {
            font-size: 12px;
            color: #17365d;
            margin-top: 20px;
        }

        .indicators {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }

        .indicators td {
            border: 1px solid #cbd5e1;
            padding: 8px;
            text-align: center;
        }

        .indicator-value {
            font-size: 15px;
            font-weight: bold;
            color: #17365d;
        }

        .indicator-label {
            color: #555;
            margin-top: 4px;
        }

        .filters {
            margin-bottom: 15px;
            padding: 8px;
            background: #f1f5f9;
        }

        .history {
            width: 100%;
            border-collapse: collapse;
        }

        .history th {
            background: #17365d;
            color: white;
            padding: 6px 4px;
            font-size: 8px;
        }

        .history td {
            border: 1px solid #cbd5e1;
            padding: 5px 4px;
            font-size: 7px;
        }

        .history tr:nth-child(even) {
            background: #f8fafc;
        }

        .footer {
            margin-top: 20px;
            text-align: right;
            color: #666;
            font-size: 8px;
        }
    </style>
</head>
<body>

    <h1>LIBREAPP</h1>
    <div class="subtitle">Reporte de historial de préstamos</div>

    <p>
        <strong>Fecha de generación:</strong>
        {{ $generatedAt->format('d/m/Y H:i') }}
    </p>

    <h2>Resumen de indicadores</h2>

    <table class="indicators">
        <tr>
            <td>
                <div class="indicator-value">{{ $summary['total'] }}</div>
                <div class="indicator-label">Total</div>
            </td>
            <td>
                <div class="indicator-value">{{ $summary['pending'] }}</div>
                <div class="indicator-label">Pendientes</div>
            </td>
            <td>
                <div class="indicator-value">{{ $summary['active'] }}</div>
                <div class="indicator-label">Activos</div>
            </td>
            <td>
                <div class="indicator-value">{{ $summary['overdue'] }}</div>
                <div class="indicator-label">Vencidos</div>
            </td>
            <td>
                <div class="indicator-value">{{ $summary['returned'] }}</div>
                <div class="indicator-label">Devueltos</div>
            </td>
            <td>
                <div class="indicator-value">{{ $summary['rejected'] }}</div>
                <div class="indicator-label">Rechazados</div>
            </td>
        </tr>
    </table>

    <h2>Filtros aplicados</h2>

    <div class="filters">
        <strong>Búsqueda:</strong>
        {{ $filters['search'] ?? 'Todas' }}

        &nbsp; | &nbsp;

        <strong>Estado:</strong>
        {{ $filters['status'] ?? 'Todos' }}

        &nbsp; | &nbsp;

        <strong>Categoría:</strong>
        {{ $filters['category_id'] ?? 'Todas' }}

        &nbsp; | &nbsp;

        <strong>Desde:</strong>
        {{ $filters['date_from'] ?? 'Sin límite' }}

        &nbsp; | &nbsp;

        <strong>Hasta:</strong>
        {{ $filters['date_to'] ?? 'Sin límite' }}
    </div>

    <h2>Historial de préstamos</h2>

    <table class="history">
        <thead>
            <tr>
                <th>ID</th>
                <th>Libro</th>
                <th>ISBN</th>
                <th>Categoría</th>
                <th>Usuario</th>
                <th>Correo</th>
                <th>Estado</th>
                <th>Préstamo</th>
                <th>Vencimiento</th>
                <th>Devolución</th>
            </tr>
        </thead>

        <tbody>
            @forelse ($loans as $loan)
                <tr>
                    <td>{{ $loan->id }}</td>
                    <td>{{ $loan->book?->title ?? 'No disponible' }}</td>
                    <td>{{ $loan->book?->isbn ?? '' }}</td>
                    <td>{{ $loan->book?->category?->name ?? '' }}</td>
                    <td>{{ $loan->user?->name ?? '' }}</td>
                    <td>{{ $loan->user?->email ?? '' }}</td>
                    <td>{{ $loan->status }}</td>
                    <td>{{ $loan->loan_date?->format('d/m/Y') }}</td>
                    <td>{{ $loan->due_date?->format('d/m/Y') }}</td>
                    <td>{{ $loan->return_date?->format('d/m/Y') ?? '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" style="text-align: center;">
                        No se encontraron préstamos con los filtros aplicados.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        LibreApp - Biblioteca Virtual
    </div>

</body>
</html>