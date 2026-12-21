<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Order;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * «Pegar de WhatsApp»: reads an order message sent from the public page and turns it into a
 * draft for the caja. Nothing is saved here: the partners review the draft and save it.
 *
 * Reads lines like "• 2 x Latte vainilla · Vaso frío ($80)" (price = the line's total), older
 * messages without the presentación ("• 2 x Latte ($110)"), "Nombre:", "Notas:" (to the end of
 * the message) and "Código de pedido: A-1221-7KM". A copy of several messages from WhatsApp
 * starts lines with "[10:32 a. m., 21/12/2026] Ana:", which is skipped.
 */
class WhatsAppOrder
{
    /** Longest message read: a real order is a few hundred characters */
    public const MAX_LENGTH = 5000;

    /** Codes made by the page or the admin: A-1221-7K, AR-1221-7KM */
    public const CODE = '/\b([A-Z0-9]{1,3}-\d{4}-['.OrderCode::ALPHABET.']{2,6})\b/u';

    /**
     * The message's parts, as written.
     *
     * @return array{lines: list<array{qty: int, name: string, presentation: ?string, price: ?int}>, customer: ?string, notes: ?string, code: ?string, total: ?int}
     */
    public static function parse(string $text): array
    {
        $text = mb_substr($text, 0, self::MAX_LENGTH);
        // WhatsApp copies add direction marks and no-break spaces
        $text = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{FEFF}]/u', '', $text) ?? '';
        $text = str_replace(["\r\n", "\r", "\u{00A0}", "\u{202F}"], ["\n", "\n", ' ', ' '], $text);

        $out = ['lines' => [], 'customer' => null, 'notes' => null, 'code' => null, 'total' => null];
        $notes = null;

        foreach (explode("\n", $text) as $raw) {
            // "[10:32 a. m., 21/12/2026] Ana López: …" when several messages are copied at once
            $line = trim(preg_replace('/^\[[^\]\n]{3,40}\]\s*[^:\n]{1,60}:\s*/u', '', $raw) ?? $raw);

            if (preg_match('/^\*?\s*c[óo]digo(?:\s+de\s+pedido)?\s*:\s*\*?\s*(\S+)/iu', $line, $m)) {
                $out['code'] ??= self::code($m[1]);
                $notes = $notes === null ? null : self::endNotes($out, $notes);

                continue;
            }
            if (preg_match('/^nombre\s*:\s*(.*)$/iu', $line, $m)) {
                $out['customer'] = self::clean($m[1], 120);
                $notes = $notes === null ? null : self::endNotes($out, $notes);

                continue;
            }
            if (preg_match('/^notas?\s*:\s*(.*)$/iu', $line, $m)) {
                $notes = [$m[1]];

                continue;
            }
            if ($notes !== null) {
                // Notes run to the end of the message, over several lines
                $notes[] = $line;

                continue;
            }
            if (preg_match('/^\*?\s*total\s*:?\s*\$?\s*([\d.,]+)\s*\*?$/iu', $line, $m)) {
                $out['total'] = self::cents($m[1]);

                continue;
            }
            if (preg_match('/^(?:[•●▪◦*\-]\s*)?(\d{1,4})\s*[xX×]\s+(.+?)(?:\s*\(\s*\$?\s*([\d.,]+)\s*\))?$/u', $line, $m)) {
                $parts = array_values(array_filter(array_map('trim', preg_split('/\s+·\s+|\s*·\s*/u', $m[2]) ?: []), 'strlen'));
                if ($parts === []) {
                    continue;
                }
                $out['lines'][] = [
                    'qty' => (int) $m[1],
                    'name' => self::clean(array_shift($parts), 120) ?? '',
                    'presentation' => $parts === [] ? null : self::clean(implode(' · ', $parts), 120),
                    'price' => isset($m[3]) && $m[3] !== '' ? self::cents($m[3]) : null,
                ];

                continue;
            }
            // A code written another way ("mi pedido es A-1221-7KM")
            if ($out['code'] === null && preg_match('/pedido|c[óo]digo/iu', $line) && preg_match(self::CODE, strtoupper($line), $m)) {
                $out['code'] = $m[1];
            }
        }

        if ($notes !== null) {
            self::endNotes($out, $notes);
        }

        return $out;
    }

    /**
     * The draft for the caja: lines at today's menu price, customer, notes, code and warnings.
     *
     * @return array{lines: list<array{variant_id: int, name: string, presentation: string, list_price: string, qty: int, unit_price: string}>, customer_id: ?int, customer_name: ?string, notes: ?string, code: ?string, warnings: list<string>}
     */
    public static function draft(string $text): array
    {
        $parsed = self::parse($text);
        $warnings = [];
        $lines = [];

        $products = MenuItem::with('variants')->orderBy('sort')->orderBy('id')->get()
            ->filter(fn (MenuItem $item) => $item->variants->isNotEmpty())
            ->groupBy(fn (MenuItem $item) => self::key($item->name))
            ->map->first();

        foreach ($parsed['lines'] as $line) {
            $label = $line['name'].($line['presentation'] ? ' · '.$line['presentation'] : '');
            if ($line['qty'] < 1) {
                continue;
            }

            /** @var MenuItem|null $product */
            $product = $products->get(self::key($line['name']));
            if (! $product) {
                $warnings[] = "«{$label}» no está en el menú, así que no lo agregué. Agrégalo a mano si es otro producto.";

                continue;
            }

            [$variant, $note] = self::pickVariant($product, $line['presentation']);
            $presentation = $variant->presentationLabel();
            $name = $product->name.' · '.$presentation;
            if ($note) {
                $warnings[] = $note;
            }

            $qty = $line['qty'];
            if ($qty > OrderBook::MAX_QTY) {
                $warnings[] = "El mensaje pide {$qty} × {$name}; lo dejé en ".OrderBook::MAX_QTY.', el máximo por renglón.';
                $qty = OrderBook::MAX_QTY;
            }

            if (! $product->available || ! $variant->available) {
                $warnings[] = "{$name} está apagado en el menú (agotado). Revisa si lo tienen antes de guardar.";
            }

            $price = OrderTotals::cents($variant->price);
            if ($line['price'] !== null && $line['price'] !== $price * $line['qty']) {
                $warnings[] = "El mensaje dice ".OrderTotals::format(OrderTotals::money($line['price']))." por {$line['qty']} × {$name}; con el precio de hoy son "
                    .OrderTotals::format(OrderTotals::money($price * $line['qty'])).'. Puse el precio de hoy; cámbialo a mano si van a cobrar el del mensaje.';
            }

            $lines[] = [
                'variant_id' => $variant->id,
                'name' => $product->name,
                'presentation' => $presentation,
                'list_price' => OrderTotals::money($price),
                'qty' => $qty,
                'unit_price' => OrderTotals::money($price),
            ];
        }

        // Customer: one active customer with that exact name (accents and case aside)
        $customerId = null;
        $customerName = $parsed['customer'];
        if ($customerName !== null) {
            $matches = Customer::where('active', true)->get()
                ->filter(fn (Customer $c) => self::key($c->name) === self::key($customerName));
            if ($matches->count() === 1) {
                $customerId = $matches->first()->id;
            } elseif ($matches->count() > 1) {
                $warnings[] = "Hay {$matches->count()} clientes que se llaman «{$customerName}». Elige el correcto en Cliente.";
            }
        }

        // Same code as an order already recorded: probably the same order pasted twice
        $code = $parsed['code'];
        if ($code !== null && ($existing = Order::where('code', $code)->first())) {
            $warnings[] = "El código {$code} ya es del pedido de {$existing->customerLabel()} del "
                .$existing->created_at->format('d/m H:i').' ('.OrderTotals::format($existing->total).', '
                .mb_strtolower(Order::STATUSES[$existing->status] ?? $existing->status).'). Puede ser el mismo pedido: revísalo antes de guardar. Si es otro, este se guarda con un código nuevo.';
        }

        if ($lines !== [] && $parsed['total'] !== null) {
            $draftTotal = OrderTotals::cents(OrderTotals::total($lines));
            if ($draftTotal !== $parsed['total']) {
                $warnings[] = 'El mensaje dice Total '.OrderTotals::format(OrderTotals::money($parsed['total'])).'; el pedido queda en '
                    .OrderTotals::format(OrderTotals::money($draftTotal)).'.';
            }
        }

        return [
            'lines' => $lines,
            'customer_id' => $customerId,
            'customer_name' => $customerId ? null : $customerName,
            'notes' => $parsed['notes'],
            'code' => $code,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /**
     * The presentación the message names, or the product's first one that is on.
     *
     * @return array{0: MenuItemVariant, 1: ?string} the variant and a warning, if any
     */
    private static function pickVariant(MenuItem $product, ?string $presentation): array
    {
        $variants = $product->variants->sortBy([['sort', 'asc'], ['id', 'asc']])->values();
        $preferOn = fn (Collection $c) => $c->firstWhere('available', true) ?? $c->first();

        if ($presentation !== null) {
            $key = self::key($presentation);
            $container = match (true) {
                str_contains($key, 'papel') => 'vaso_papel',
                str_contains($key, 'botella'), (bool) preg_match('/\bpet\b/', $key) => 'pet',
                str_contains($key, 'vaso') => 'vaso',
                default => null,
            };
            $temperature = match (true) {
                (bool) preg_match('/\bfri[oa]s?\b|helad/', $key) => 'frio',
                str_contains($key, 'calient') => 'caliente',
                default => null,
            };

            $matches = $variants
                ->when($container, fn (Collection $c) => $c->where('container', $container))
                ->when($temperature, fn (Collection $c) => $c->where('temperature', $temperature));
            if (($container || $temperature) && $matches->isNotEmpty()) {
                return [$preferOn($matches), null];
            }

            $chosen = $preferOn($variants);

            return [$chosen, "{$product->name} no tiene «{$presentation}» en el menú; puse {$chosen->presentationLabel()}. Revísalo."];
        }

        // Older messages (before presentaciones) name only the product
        $chosen = $preferOn($variants);
        $choices = $variants->where('available', true)->count();

        return [$chosen, $choices > 1
            ? "El mensaje no dice la presentación de {$product->name}; puse {$chosen->presentationLabel()}. Revísala."
            : null];
    }

    /** "Latte Vainilla", "latte  vainilla" and "Latté vainilla" are the same product */
    public static function key(string $name): string
    {
        return trim(preg_replace('/\s+/', ' ', Str::lower(Str::ascii($name))) ?? '');
    }

    /** "1,234.50" (es-MX) → 123450 */
    public static function cents(string $amount): ?int
    {
        $amount = str_replace(',', '', trim($amount, " .\t"));

        return is_numeric($amount) && (float) $amount <= 99999999 ? (int) round((float) $amount * 100) : null;
    }

    /** A valid order code, upper-cased, or null */
    public static function code(string $text): ?string
    {
        return preg_match(self::CODE, strtoupper(trim($text, " *._")), $m) ? $m[1] : null;
    }

    private static function clean(?string $text, int $max): ?string
    {
        $text = trim((string) $text, " \t*_");

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    /** Join the notes' lines; returns null so the caller stops collecting */
    private static function endNotes(array &$out, array $notes): null
    {
        $text = trim(implode("\n", $notes));
        $out['notes'] = $text === '' ? null : mb_substr($text, 0, 2000);

        return null;
    }
}
