<?php

namespace App\Support;

use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\OrderPromotion;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tablero y Reportes: sales and cobros for a range of days (app time zone, America/Mexico_City).
 *
 * - A sale counts on the day it was delivered (orders.delivered_at, status entregado).
 *   Cancelled and still-open orders never count.
 * - A cobro counts on the day it was received (payments.paid_at); annulled cobros never count.
 * - Cost is the unit_cost copied on each order line; a line without a cost counts as 0 and is
 *   reported (missingCost), because its margin then looks higher than it is.
 *
 * All sums are in whole centavos (OrderTotals). Every table is
 * ['key', 'title', 'columns' => [key => [label, type]], 'rows' => [...], 'total' => row|null]
 * with raw values, so the page, the widgets and the CSV read the same figures.
 * Types: text, date, int, money (centavos), pct (0.55 = 55 %, null = no figure).
 *
 * Visitas come from visit_days (App\Support\VisitCounter): one visita = one browser in one day.
 * They are compared with the WhatsApp orders recorded that day (orders.created_at, not cancelled).
 */
class Reports
{
    public const PRESETS = [
        'hoy' => 'Hoy',
        'ayer' => 'Ayer',
        'semana' => 'Esta semana',
        'semana_pasada' => 'Semana pasada',
        'mes' => 'Este mes',
        'mes_pasado' => 'Mes pasado',
        'rango' => 'Elegir fechas',
    ];

    public const TABLES = [
        'dia' => 'Por día',
        'producto' => 'Por producto',
        'presentacion' => 'Por presentación',
        'socio' => 'Por socio',
        'pago' => 'Por forma de pago',
        'promocion' => 'Promociones',
        'visitas' => 'Visitas a la página',
    ];

    /** A custom range longer than this is cut (the Por día table lists every day) */
    public const MAX_DAYS = 400;

    public readonly CarbonImmutable $from;

    public readonly CarbonImmutable $until;

    private ?Collection $orders = null;

    private ?Collection $payments = null;

    public function __construct(CarbonImmutable $from, CarbonImmutable $until)
    {
        $from = $from->startOfDay();
        $until = $until->endOfDay();
        if ($until < $from) {
            [$from, $until] = [$until->startOfDay(), $from->endOfDay()];
        }
        if ($from->diffInDays($until) >= self::MAX_DAYS) {
            $until = $from->addDays(self::MAX_DAYS - 1)->endOfDay();
        }
        $this->from = $from;
        $this->until = $until;
    }

    /** Range for a preset; «rango» takes the two dates (Y-m-d), today when missing. Weeks start on Monday. */
    public static function forPreset(string $preset, ?string $from = null, ?string $until = null): self
    {
        $today = CarbonImmutable::now()->startOfDay();

        [$start, $end] = match ($preset) {
            'ayer' => [$today->subDay(), $today->subDay()],
            'semana' => [$today->startOfWeek(CarbonImmutable::MONDAY), $today],
            'semana_pasada' => [$today->startOfWeek(CarbonImmutable::MONDAY)->subWeek(), $today->startOfWeek(CarbonImmutable::MONDAY)->subDay()],
            'mes' => [$today->startOfMonth(), $today],
            'mes_pasado' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
            'rango' => [self::date($from) ?? $today, self::date($until) ?? self::date($from) ?? $today],
            default => [$today, $today],
        };

        return new self($start, $end);
    }

    private static function date(?string $value): ?CarbonImmutable
    {
        if (blank($value)) {
            return null;
        }
        try {
            return CarbonImmutable::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /** "21 dic 2026" or "1 al 21 dic 2026" */
    public function label(): string
    {
        $f = $this->from->locale('es');
        $u = $this->until->locale('es');
        if ($f->isSameDay($u)) {
            return $f->isoFormat('D MMM YYYY');
        }
        if ($f->isSameMonth($u)) {
            return $f->isoFormat('D').' al '.$u->isoFormat('D MMM YYYY');
        }
        if ($f->isSameYear($u)) {
            return $f->isoFormat('D MMM').' al '.$u->isoFormat('D MMM YYYY');
        }

        return $f->isoFormat('D MMM YYYY').' al '.$u->isoFormat('D MMM YYYY');
    }

    /** "2026-12-01-a-2026-12-21", for file names */
    public function slug(): string
    {
        $f = $this->from->toDateString();
        $u = $this->until->toDateString();

        return $f === $u ? $f : "{$f}-a-{$u}";
    }

    /** Delivered orders of the range, with their lines */
    public function orders(): Collection
    {
        return $this->orders ??= Order::sold()
            ->whereBetween('delivered_at', [$this->from, $this->until])
            ->with('items')
            ->orderBy('delivered_at')
            ->get();
    }

    /** Valid cobros received in the range */
    public function payments(): Collection
    {
        return $this->payments ??= Payment::valid()
            ->whereBetween('paid_at', [$this->from, $this->until])
            ->orderBy('paid_at')
            ->get();
    }

    /**
     * Headline figures: sales, orders, average ticket, cost, gross margin, money received.
     *
     * @return array{sales:int,orders:int,ticket:?int,cost:int,margin:int,margin_pct:?float,units:int,received:int,missing_cost:int}
     */
    public function summary(): array
    {
        $sales = $cost = $units = $missing = 0;
        foreach ($this->orders() as $order) {
            $sales += OrderTotals::cents($order->total);
            foreach ($order->items as $item) {
                $cost += $item->qty * OrderTotals::cents($item->unit_cost);
                $units += $item->qty;
                if ($item->unit_cost === null) {
                    $missing += $item->qty;
                }
            }
        }
        $count = $this->orders()->count();

        return [
            'sales' => $sales,
            'orders' => $count,
            'ticket' => $count > 0 ? intdiv($sales + intdiv($count, 2), $count) : null,
            'cost' => $cost,
            'margin' => $sales - $cost,
            'margin_pct' => self::pct($sales - $cost, $sales),
            'units' => $units,
            'received' => $this->payments()->sum(fn (Payment $p) => OrderTotals::cents($p->amount)),
            'missing_cost' => $missing,
        ];
    }

    /** What customers owe right now on delivered orders (not tied to the range) */
    public static function owed(): array
    {
        $orders = Order::toCollect()->get(['id', 'customer_id', 'total', 'paid']);

        return [
            'amount' => $orders->sum(fn (Order $o) => OrderTotals::cents($o->total) - OrderTotals::cents($o->paid)),
            'orders' => $orders->count(),
            'customers' => $orders->whereNotNull('customer_id')->pluck('customer_id')->unique()->count(),
        ];
    }

    public function table(string $key): array
    {
        return match ($key) {
            'dia' => $this->byDay(),
            'producto' => $this->byProduct(),
            'presentacion' => $this->byPresentation(),
            'socio' => $this->byPartner(),
            'pago' => $this->byMethod(),
            'promocion' => $this->byPromotion(),
            'visitas' => $this->byVisits(),
            default => throw new \InvalidArgumentException("Reporte desconocido: {$key}"),
        };
    }

    /** @return array<string, array> every table, in page order */
    public function tables(): array
    {
        return collect(array_keys(self::TABLES))->mapWithKeys(fn ($k) => [$k => $this->table($k)])->all();
    }

    /** Every day of the range (up to today), with or without sales */
    public function byDay(): array
    {
        $days = [];
        $last = $this->until->min(CarbonImmutable::now()->endOfDay());
        for ($d = $this->from; $d <= $last; $d = $d->addDay()) {
            $days[$d->toDateString()] = ['date' => $d->toDateString(), 'orders' => 0, 'sales' => 0, 'cost' => 0];
        }
        foreach ($this->orders() as $order) {
            $day = $order->delivered_at->toDateString();
            $days[$day] ??= ['date' => $day, 'orders' => 0, 'sales' => 0, 'cost' => 0];
            $days[$day]['orders']++;
            $days[$day]['sales'] += OrderTotals::cents($order->total);
            $days[$day]['cost'] += $order->items->sum(fn ($i) => $i->qty * OrderTotals::cents($i->unit_cost));
        }
        ksort($days);

        $rows = array_map(fn ($r) => $r + ['margin' => $r['sales'] - $r['cost'], 'margin_pct' => self::pct($r['sales'] - $r['cost'], $r['sales'])], array_values($days));

        return $this->make('dia', [
            'date' => ['Fecha', 'date'],
            'orders' => ['Pedidos', 'int'],
            'sales' => ['Ventas', 'money'],
            'cost' => ['Costo', 'money'],
            'margin' => ['Margen', 'money'],
            'margin_pct' => ['Margen %', 'pct'],
        ], $rows, ['date' => 'Total'] + $this->sumRow($rows, ['orders', 'sales', 'cost', 'margin']), marginOf: true);
    }

    /** Products by the name on the order line (so a past sale keeps its name), best sellers first */
    public function byProduct(): array
    {
        $rows = $this->lineGroups(fn ($item) => $item->name, 'product');

        $columns = [
            'product' => ['Producto', 'text'],
            'units' => ['Unidades', 'int'],
            'sales' => ['Ventas', 'money'],
            'cost' => ['Costo', 'money'],
            'margin' => ['Margen', 'money'],
            'margin_pct' => ['Margen %', 'pct'],
            'share' => ['% de ventas', 'pct'],
        ];

        return $this->make('producto', $columns, $rows, ['product' => 'Total'] + $this->sumRow($rows, ['units', 'sales', 'cost', 'margin']), marginOf: true, share: true);
    }

    /** Bottle or cup, cold or hot: what to restock */
    public function byPresentation(): array
    {
        $rows = $this->lineGroups(
            fn ($item) => $item->container ? MenuItemVariant::label($item->container, $item->temperature) : 'Sin presentación',
            'presentation',
        );

        return $this->make('presentacion', [
            'presentation' => ['Presentación', 'text'],
            'units' => ['Unidades', 'int'],
            'sales' => ['Ventas', 'money'],
            'cost' => ['Costo', 'money'],
            'margin' => ['Margen', 'money'],
            'margin_pct' => ['Margen %', 'pct'],
            'share' => ['% de ventas', 'pct'],
        ], $rows, ['presentation' => 'Total'] + $this->sumRow($rows, ['units', 'sales', 'cost', 'margin']), marginOf: true, share: true);
    }

    /**
     * Each partner (admin user): the sales they recorded (delivered in the range) and the money
     * they received in the range, by method. Shows who holds the cash; the split is theirs.
     */
    public function byPartner(): array
    {
        $users = User::orderBy('id')->pluck('name', 'id');
        $blank = ['orders' => 0, 'sales' => 0, 'cash' => 0, 'transfer' => 0];
        $rows = [];
        foreach ($users as $id => $name) {
            $rows[$id] = ['partner' => $name] + $blank;
        }
        $none = ['partner' => 'Sin usuario'] + $blank;

        foreach ($this->orders() as $order) {
            $row = &$this->partnerRow($rows, $none, $order->created_by);
            $row['orders']++;
            $row['sales'] += OrderTotals::cents($order->total);
            unset($row);
        }
        foreach ($this->payments() as $payment) {
            $row = &$this->partnerRow($rows, $none, $payment->received_by);
            $row[$payment->method === 'transferencia' ? 'transfer' : 'cash'] += OrderTotals::cents($payment->amount);
            unset($row);
        }

        $rows = array_values($rows);
        if ($none['orders'] || $none['cash'] || $none['transfer']) {
            $rows[] = $none;
        }
        $rows = array_map(fn ($r) => $r + ['received' => $r['cash'] + $r['transfer']], $rows);

        return $this->make('socio', [
            'partner' => ['Socio', 'text'],
            'orders' => ['Pedidos registrados', 'int'],
            'sales' => ['Ventas registradas', 'money'],
            'cash' => ['Efectivo recibido', 'money'],
            'transfer' => ['Transferencias recibidas', 'money'],
            'received' => ['Total recibido', 'money'],
        ], $rows, ['partner' => 'Total'] + $this->sumRow($rows, ['orders', 'sales', 'cash', 'transfer', 'received']));
    }

    private function &partnerRow(array &$rows, array &$none, ?int $userId): array
    {
        if ($userId !== null && isset($rows[$userId])) {
            return $rows[$userId];
        }

        return $none;
    }

    /** Cash against transfers, by the day each cobro was received */
    public function byMethod(): array
    {
        $rows = [];
        foreach (Payment::METHODS as $method => $label) {
            $mine = $this->payments()->where('method', $method);
            $rows[] = ['method' => $label, 'count' => $mine->count(), 'amount' => $mine->sum(fn (Payment $p) => OrderTotals::cents($p->amount))];
        }

        return $this->make('pago', [
            'method' => ['Forma de pago', 'text'],
            'count' => ['Cobros', 'int'],
            'amount' => ['Monto', 'money'],
            'share' => ['% del total', 'pct'],
        ], $rows, ['method' => 'Total'] + $this->sumRow($rows, ['count', 'amount']), share: true, shareOf: 'amount');
    }

    /** What each promoción took off the delivered orders of the range (sales are already net of it) */
    public function byPromotion(): array
    {
        $rows = [];
        $used = OrderPromotion::whereIn('order_id', $this->orders()->pluck('id'))->orderBy('name')->get();
        foreach ($used->groupBy(fn (OrderPromotion $p) => $p->promotion_id ? 'p'.$p->promotion_id : 'n'.$p->name) as $group) {
            $first = $group->first();
            $rows[] = [
                'promotion' => $first->name.($first->code ? ' (cupón '.$first->code.')' : ''),
                'orders' => $group->pluck('order_id')->unique()->count(),
                'discount' => $group->sum(fn (OrderPromotion $p) => OrderTotals::cents($p->amount)),
            ];
        }
        usort($rows, fn ($a, $b) => $b['discount'] <=> $a['discount']);

        return $this->make('promocion', [
            'promotion' => ['Promoción', 'text'],
            'orders' => ['Pedidos que la usaron', 'int'],
            'discount' => ['Descuento', 'money'],
        ], $rows, ['promotion' => 'Total'] + $this->sumRow($rows, ['orders', 'discount']));
    }

    /**
     * Visitas to the menu page and WhatsApp orders of the range.
     *
     * @return array{visitors:int,views:int,whatsapp:int,rate:?float}
     */
    public function visitSummary(): array
    {
        $total = $this->byVisits()['total'];

        return [
            'visitors' => $total['visitors'] ?? 0,
            'views' => $total['views'] ?? 0,
            'whatsapp' => $total['whatsapp'] ?? 0,
            'rate' => $total['rate'] ?? null,
        ];
    }

    /** Every day of the range (up to today): visitas, page views and WhatsApp orders recorded */
    public function byVisits(): array
    {
        $days = [];
        $last = $this->until->min(CarbonImmutable::now()->endOfDay());
        for ($d = $this->from; $d <= $last; $d = $d->addDay()) {
            $days[$d->toDateString()] = ['date' => $d->toDateString(), 'visitors' => 0, 'views' => 0, 'whatsapp' => 0];
        }

        $counted = DB::table('visit_days')
            ->whereBetween('day', [$this->from->toDateString(), $this->until->toDateString()])
            ->get(['day', 'visitors', 'views']);
        foreach ($counted as $row) {
            $day = substr((string) $row->day, 0, 10);
            $days[$day] ??= ['date' => $day, 'visitors' => 0, 'views' => 0, 'whatsapp' => 0];
            $days[$day]['visitors'] = (int) $row->visitors;
            $days[$day]['views'] = (int) $row->views;
        }

        $orders = Order::where('source', 'whatsapp')
            ->where('status', '!=', 'cancelado')
            ->whereBetween('created_at', [$this->from, $this->until])
            ->pluck('created_at');
        foreach ($orders as $createdAt) {
            $day = $createdAt->toDateString();
            $days[$day] ??= ['date' => $day, 'visitors' => 0, 'views' => 0, 'whatsapp' => 0];
            $days[$day]['whatsapp']++;
        }
        ksort($days);

        $rows = array_map(fn ($r) => $r + ['rate' => self::pct($r['whatsapp'], $r['visitors'])], array_values($days));
        $total = ['date' => 'Total'] + $this->sumRow($rows, ['visitors', 'views', 'whatsapp']);
        $total['rate'] = self::pct($total['whatsapp'], $total['visitors']);

        return $this->make('visitas', [
            'date' => ['Fecha', 'date'],
            'visitors' => ['Visitas', 'int'],
            'views' => ['Vistas de la página', 'int'],
            'whatsapp' => ['Pedidos por WhatsApp', 'int'],
            'rate' => ['Pedidos / visitas', 'pct'],
        ], $rows, $total);
    }

    /** Groups order lines by $keyOf, biggest sales first (then most units, then name) */
    private function lineGroups(callable $keyOf, string $labelKey): array
    {
        $groups = [];
        foreach ($this->orders() as $order) {
            foreach ($order->items as $item) {
                $key = (string) $keyOf($item);
                $groups[$key] ??= [$labelKey => $key, 'units' => 0, 'sales' => 0, 'cost' => 0];
                $groups[$key]['units'] += $item->qty;
                $groups[$key]['sales'] += OrderTotals::cents($item->line_total);
                $groups[$key]['cost'] += $item->qty * OrderTotals::cents($item->unit_cost);
            }
        }
        $rows = array_values($groups);
        usort($rows, fn ($a, $b) => [$b['sales'], $b['units'], $a[$labelKey]] <=> [$a['sales'], $a['units'], $b[$labelKey]]);

        return array_map(fn ($r) => $r + ['margin' => $r['sales'] - $r['cost'], 'margin_pct' => self::pct($r['sales'] - $r['cost'], $r['sales'])], $rows);
    }

    private function sumRow(array $rows, array $keys): array
    {
        $sum = [];
        foreach ($keys as $key) {
            $sum[$key] = array_sum(array_column($rows, $key));
        }

        return $sum;
    }

    private function make(string $key, array $columns, array $rows, ?array $total, bool $marginOf = false, bool $share = false, string $shareOf = 'sales'): array
    {
        if ($marginOf && $total !== null) {
            $total['margin_pct'] = self::pct($total['margin'], $total['sales']);
        }
        if ($share) {
            $all = $total[$shareOf] ?? 0;
            $rows = array_map(fn ($r) => $r + ['share' => self::pct($r[$shareOf], $all)], $rows);
            if ($total !== null) {
                $total['share'] = $all > 0 ? 1.0 : null;
            }
        }

        return [
            'key' => $key,
            'title' => self::TABLES[$key],
            'columns' => array_map(fn ($c) => ['label' => $c[0], 'type' => $c[1]], $columns),
            'rows' => $rows,
            'total' => $rows === [] ? null : $total,
        ];
    }

    private static function pct(int $part, int $whole): ?float
    {
        return $whole > 0 ? $part / $whole : null;
    }

    /** A cell as shown on the page: "$1,234.50", "55 %", "lun 21 dic", "—" */
    public static function display(mixed $value, string $type): string
    {
        if ($value === null) {
            return '—';
        }

        return match ($type) {
            'money' => OrderTotals::format(OrderTotals::money((int) $value)),
            'pct' => round((float) $value * 100).' %',
            'int' => number_format((int) $value),
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value)
                ? CarbonImmutable::parse($value)->locale('es')->isoFormat('ddd D MMM')
                : (string) $value,
            default => (string) $value,
        };
    }

    /** A cell for the CSV: money as 1234.50, percentages as 55.0, dates as 2026-12-21 */
    public static function raw(mixed $value, string $type): string
    {
        if ($value === null) {
            return '';
        }

        return match ($type) {
            'money' => OrderTotals::money((int) $value),
            'pct' => number_format((float) $value * 100, 1, '.', ''),
            'int' => (string) (int) $value,
            default => self::safeText((string) $value),
        };
    }

    /** A spreadsheet runs a cell that starts with = + - @ as a formula: make it plain text */
    private static function safeText(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    /** One table as CSV (UTF-8 with BOM so Excel shows accents; comma separated) */
    public static function csv(array $table): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\u{FEFF}");
        fputcsv($out, array_column($table['columns'], 'label'), ',', '"', '');
        $lines = $table['rows'];
        if ($table['total'] !== null) {
            $lines[] = $table['total'];
        }
        foreach ($lines as $row) {
            $cells = [];
            foreach ($table['columns'] as $key => $column) {
                $cells[] = self::raw($row[$key] ?? null, $column['type']);
            }
            fputcsv($out, $cells, ',', '"', '');
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $csv;
    }
}
