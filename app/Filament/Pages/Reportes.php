<?php

namespace App\Filament\Pages;

use App\Support\Reports;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reportes: sales by day, product, presentación and partner, cobros by method and visitas to
 * the menu page, for a range of days, each with a CSV download. Figures come from App\Support\Reports.
 */
class Reportes extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $navigationLabel = 'Reportes';

    protected static ?string $title = 'Reportes';

    protected static ?string $slug = 'reportes';

    protected static ?int $navigationSort = 0;

    protected string $view = 'filament.pages.reportes';

    #[Url]
    public string $periodo = 'semana';

    #[Url]
    public ?string $desde = null;

    #[Url]
    public ?string $hasta = null;

    public function mount(): void
    {
        if (! array_key_exists($this->periodo, Reports::PRESETS)) {
            $this->periodo = 'semana';
        }
        $this->form->fill(['periodo' => $this->periodo, 'desde' => $this->desde, 'hasta' => $this->hasta]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(['default' => 1, 'sm' => 3])->schema([
                Select::make('periodo')
                    ->label('Periodo')
                    ->options(Reports::PRESETS)
                    ->selectablePlaceholder(false)
                    ->live()
                    ->afterStateUpdated(function (?string $state) {
                        if ($state === 'rango' && blank($this->desde)) {
                            $report = $this->report();
                            $this->desde = $report->from->toDateString();
                            $this->hasta = $report->until->toDateString();
                        }
                    }),
                DatePicker::make('desde')
                    ->label('Desde')
                    ->live()
                    ->maxDate(now())
                    ->visible(fn (Get $get) => $get('periodo') === 'rango'),
                DatePicker::make('hasta')
                    ->label('Hasta')
                    ->live()
                    ->maxDate(now())
                    ->visible(fn (Get $get) => $get('periodo') === 'rango'),
            ]),
        ]);
    }

    public function report(): Reports
    {
        return Reports::forPreset($this->periodo, $this->desde, $this->hasta);
    }

    /** «Descargar CSV» of one table */
    public function downloadCsv(string $table): StreamedResponse
    {
        abort_unless(array_key_exists($table, Reports::TABLES), 404);
        $report = $this->report();
        $csv = Reports::csv($report->table($table));
        $name = 'arcana-'.str($report::TABLES[$table])->slug().'-'.$report->slug().'.csv';

        return response()->streamDownload(fn () => print ($csv), $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    protected function getViewData(): array
    {
        $report = $this->report();

        return [
            'report' => $report,
            'summary' => $report->summary(),
            'visits' => $report->visitSummary(),
            'owed' => Reports::owed(),
            'tables' => $report->tables(),
            'notes' => [
                'dia' => 'Una venta cuenta el día que se entregó. Los pedidos cancelados o sin entregar no cuentan.',
                'producto' => 'Por el nombre con que se vendió. Margen % es sobre las ventas de ese producto.',
                'presentacion' => 'Cuántas botellas y vasos salieron, para reponer.',
                'socio' => 'Ventas que registró cada uno (entregadas en estas fechas) y dinero que recibió en estas fechas. El reparto entre socios lo hacen ustedes.',
                'pago' => 'Un cobro cuenta el día que se recibió. Los cobros anulados no cuentan.',
                'visitas' => 'Una visita es una persona en un día, aunque abra la página varias veces. No cuentan robots ni quien abrió el panel. Pedidos por WhatsApp: los pegados ese día, sin los cancelados. Se cuenta desde la versión 1.14.0.',
            ],
        ];
    }
}
