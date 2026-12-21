<x-filament-panels::page>
    {{ $this->form }}

    <div class="arcana-kpis" data-range="{{ $report->slug() }}">
        <div class="arcana-kpi">
            <span>Ventas · {{ $report->label() }}</span>
            <strong>{{ \App\Support\Reports::display($summary['sales'], 'money') }}</strong>
            <small>{{ $summary['orders'] === 1 ? '1 pedido' : $summary['orders'].' pedidos' }} · {{ $summary['units'] === 1 ? '1 bebida' : $summary['units'].' bebidas' }}</small>
        </div>
        <div class="arcana-kpi">
            <span>Ticket promedio</span>
            <strong>{{ \App\Support\Reports::display($summary['ticket'], 'money') }}</strong>
            <small>Ventas entre pedidos</small>
        </div>
        <div class="arcana-kpi">
            <span>Margen bruto</span>
            <strong>{{ \App\Support\Reports::display($summary['margin'], 'money') }}</strong>
            <small>{{ \App\Support\Reports::display($summary['margin_pct'], 'pct') }} · costo {{ \App\Support\Reports::display($summary['cost'], 'money') }}</small>
        </div>
        <div class="arcana-kpi">
            <span>Cobrado</span>
            <strong>{{ \App\Support\Reports::display($summary['received'], 'money') }}</strong>
            <small>Efectivo y transferencias recibidos</small>
        </div>
        <div class="arcana-kpi">
            <span>Por cobrar hoy</span>
            <strong @class(['is-owed' => $owed['amount'] > 0])>{{ \App\Support\Reports::display($owed['amount'], 'money') }}</strong>
            <small>{{ $owed['orders'] === 1 ? '1 pedido entregado' : $owed['orders'].' pedidos entregados' }} sin pagar</small>
        </div>
        <div class="arcana-kpi">
            <span>Visitas a la página</span>
            <strong>{{ \App\Support\Reports::display($visits['visitors'], 'int') }}</strong>
            <small>{{ $visits['whatsapp'] === 1 ? '1 pedido' : $visits['whatsapp'].' pedidos' }} por WhatsApp{{ $visits['rate'] !== null ? ' · '.\App\Support\Reports::display($visits['rate'], 'pct') : '' }}</small>
        </div>
    </div>

    @if ($summary['missing_cost'] > 0)
        <p class="arcana-report-warning">
            {{ $summary['missing_cost'] === 1 ? '1 bebida vendida no tiene' : $summary['missing_cost'].' bebidas vendidas no tienen' }}
            costo guardado (se cuenta como $0), así que el margen se ve más alto de lo que es.
        </p>
    @endif

    <p class="arcana-report-note">Margen bruto = ventas − costo de lo vendido. No incluye equipo ni gastos fijos.</p>

    @foreach ($tables as $key => $table)
        <x-filament::section :heading="$table['title']" :description="$notes[$key] ?? null">
            <x-slot name="afterHeader">
                <x-filament::button
                    size="sm"
                    color="gray"
                    icon="heroicon-o-arrow-down-tray"
                    wire:click="downloadCsv('{{ $key }}')"
                >
                    Descargar CSV
                </x-filament::button>
            </x-slot>

            @include('filament.reports.table', ['table' => $table])
        </x-filament::section>
    @endforeach

    <style>
        .arcana-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); gap: .75rem; }
        .arcana-kpi { display: grid; gap: .15rem; padding: .9rem 1rem; border-radius: .75rem; background: #fff; box-shadow: 0 0 0 1px rgb(3 7 18 / .06); }
        .dark .arcana-kpi { background: rgb(255 255 255 / .05); box-shadow: 0 0 0 1px rgb(255 255 255 / .1); }
        .arcana-kpi span { font-size: .8rem; color: rgb(107 114 128); }
        .arcana-kpi strong { font-size: 1.5rem; font-weight: 600; font-variant-numeric: tabular-nums; }
        .arcana-kpi strong.is-owed { color: rgb(220 38 38); }
        .arcana-kpi small { font-size: .75rem; color: rgb(107 114 128); }
        .arcana-report-note { font-size: .8rem; color: rgb(107 114 128); }
        .arcana-report-warning { font-size: .875rem; padding: .6rem .8rem; border-radius: .5rem; background: rgb(254 243 199); color: rgb(146 64 14); }
    </style>
</x-filament-panels::page>
