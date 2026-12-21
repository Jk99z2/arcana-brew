{{-- One report table (App\Support\Reports): $table, optional $empty text --}}
@php($types = array_column($table['columns'], 'type'))
@if ($table['rows'] === [])
    <p class="arcana-report-empty">{{ $empty ?? 'Sin datos en estas fechas.' }}</p>
@else
    <div class="arcana-report-scroll">
        <table class="arcana-report" data-report="{{ $table['key'] }}">
            <thead>
                <tr>
                    @foreach ($table['columns'] as $column)
                        <th class="{{ in_array($column['type'], ['text', 'date']) ? '' : 'num' }}">{{ $column['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($table['rows'] as $row)
                    <tr @class(['is-zero' => ($row['sales'] ?? $row['received'] ?? $row['amount'] ?? $row['visitors'] ?? 1) === 0])>
                        @foreach ($table['columns'] as $key => $column)
                            <td class="{{ in_array($column['type'], ['text', 'date']) ? '' : 'num' }}">{{ \App\Support\Reports::display($row[$key] ?? null, $column['type']) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
            @if ($table['total'] !== null)
                <tfoot>
                    <tr>
                        @foreach ($table['columns'] as $key => $column)
                            <td class="{{ in_array($column['type'], ['text', 'date']) ? '' : 'num' }}">{{ \App\Support\Reports::display($table['total'][$key] ?? null, $column['type']) }}</td>
                        @endforeach
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
@endif

@once
    <style>
        .arcana-report-scroll { overflow-x: auto; }
        .arcana-report { width: 100%; border-collapse: collapse; font-size: .875rem; }
        .arcana-report th, .arcana-report td { padding: .45rem .6rem; text-align: left; white-space: nowrap; border-bottom: 1px solid rgb(229 231 235); }
        .dark .arcana-report th, .dark .arcana-report td { border-color: rgb(255 255 255 / .1); }
        .arcana-report th { font-weight: 600; font-size: .75rem; color: rgb(107 114 128); }
        .arcana-report .num { text-align: right; font-variant-numeric: tabular-nums; }
        .arcana-report tfoot td { font-weight: 600; border-bottom: 0; }
        .arcana-report tr.is-zero td { color: rgb(156 163 175); }
        .arcana-report-empty { font-size: .875rem; color: rgb(107 114 128); }
    </style>
@endonce
