<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\PushSubscription;
use App\Support\CafeSettings;
use App\Support\OrderAlerts;
use App\Support\OrderBook;
use App\Support\OrderTotals;
use App\Support\Promotions;
use App\Support\WebPush;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Pedidos en línea, customer side. Like the menu page these routes have no session and set no
 * cookie: the order's secret address (/pedido/{public_token}) is what lets the customer see it,
 * cancel it while it's Nuevo, and get its avisos. The cart sends JSON with fetch(); a form on
 * another site can't send JSON here, which (with the rate limits) keeps out junk orders.
 *
 * Only customers the staff switch on in Clientes can order (1.19.0): their own link
 * /pedir/{order_key} shows the menu with «Hacer mi pedido», and the cart sends that key. The
 * public menu (/) offers WhatsApp only.
 *
 * Prices always come from the menu, never from the browser. Payment is at pickup (Cobros).
 */
class OnlineOrderController extends Controller
{
    public function store(Request $request, CafeSettings $settings): JsonResponse
    {
        if (! $request->isJson()) {
            return response()->json(['message' => 'Envía el pedido desde la página.'], 415);
        }
        if (! $settings->all()['online_orders']) {
            return response()->json(['message' => 'Por ahora no estamos recibiendo pedidos en línea. Puedes mandarlo por WhatsApp.'], 403);
        }
        // Field people never see: only bots fill it in
        if (filled($request->input('website'))) {
            return response()->json(['message' => 'No pudimos recibir tu pedido.'], 422);
        }

        // Only customers switched on in Clientes, from their own link (/pedir/{order_key})
        $customer = Customer::forOrderKey($request->input('key'));
        if (! $customer) {
            return response()->json(['message' => 'Esta liga para pedir ya no funciona. Pídenos una nueva o manda tu pedido por WhatsApp.'], 403);
        }

        $limits = config('cafe.online');
        $data = Validator::make($request->all(), [
            'notes' => ['nullable', 'string', 'max:300'],
            'coupon' => ['nullable', 'string', 'max:30'],
            'lines' => ['required', 'array', 'min:1', 'max:'.$limits['max_lines']],
            'lines.*.id' => ['required', 'integer'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:'.$limits['max_qty']],
        ], [
            'lines.required' => 'Tu pedido está vacío.',
            'lines.min' => 'Tu pedido está vacío.',
            'lines.max' => 'Son demasiados productos para un pedido.',
            'lines.*.qty.max' => 'Son hasta '.$limits['max_qty'].' de cada producto. Para más, escríbenos por WhatsApp.',
        ], ['notes' => 'notas'])->validate();

        $open = Order::open()->where('source', 'web')->where('customer_id', $customer->id)->count();
        if ($open >= $limits['max_open_per_customer']) {
            throw ValidationException::withMessages(['lines' => 'Ya tienes '.$open.' pedidos en curso. Espera a recogerlos o escríbenos por WhatsApp.']);
        }

        $lines = array_map(fn ($line) => array_intersect_key($line, array_flip(['variant_id', 'qty', 'unit_price'])), $this->menuLines($data['lines']));

        // Name and phone as they are in Clientes: sellos and cuenta as for any order with a customer
        $order = DB::transaction(function () use ($customer, $lines, $data) {
            $order = OrderBook::save([
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'source' => 'web',
                'notes' => trim((string) ($data['notes'] ?? '')),
                'coupon_code' => $data['coupon'] ?? null,
            ], $lines);
            $order->forceFill([
                'public_token' => Str::random(40),
                'customer_phone' => $customer->phone,
            ])->save();

            return $order;
        });

        OrderAlerts::newOnlineOrder($order);

        return response()->json([
            'code' => $order->code,
            'url' => $order->trackingUrl(),
            'token' => $order->public_token,
        ], 201);
    }

    /**
     * What the cart will cost with today's promociones and the cupón typed, before ordering.
     * Same rules as the order itself (App\Support\Promotions); nothing is saved.
     */
    public function quote(Request $request, CafeSettings $settings): JsonResponse
    {
        if (! $request->isJson()) {
            return response()->json(['message' => 'Envía el pedido desde la página.'], 415);
        }
        if (! $settings->all()['online_orders']) {
            return response()->json(['message' => 'Por ahora no estamos recibiendo pedidos en línea.'], 403);
        }
        // Same as ordering: only from a customer's own link
        if (! Customer::forOrderKey($request->input('key'))) {
            return response()->json(['message' => 'Esta liga para pedir ya no funciona.'], 403);
        }
        $limits = config('cafe.online');
        $data = Validator::make($request->all(), [
            'coupon' => ['nullable', 'string', 'max:30'],
            'lines' => ['required', 'array', 'min:1', 'max:'.$limits['max_lines']],
            'lines.*.id' => ['required', 'integer'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:'.$limits['max_qty']],
        ])->validate();

        $result = Promotions::calculate(
            array_map(fn ($line) => $line + ['key' => $line['variant_id']], $this->menuLines($data['lines'])),
            $data['coupon'] ?? null,
            now(),
            'online',
        );

        return response()->json([
            'subtotal' => OrderTotals::format(OrderTotals::money($result['subtotal'])),
            'discount' => $result['discount'],
            'discounts' => array_map(fn ($a) => [
                'name' => $a['promotion']->name,
                'amount' => '−'.OrderTotals::format(OrderTotals::money($a['cents'])),
            ], $result['applied']),
            'total' => OrderTotals::format(OrderTotals::money(max(0, $result['subtotal'] - $result['discount']))),
            'coupon_error' => $result['coupon_error'],
        ], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * The cart's lines priced from the menu. Same presentación twice = one line; only what the
     * page shows can be ordered.
     *
     * @return list<array{variant_id: int, menu_item_id: int, qty: int, unit_price: string}>
     */
    private function menuLines(array $cartLines): array
    {
        $limits = config('cafe.online');
        $qty = [];
        foreach ($cartLines as $line) {
            $qty[(int) $line['id']] = ($qty[(int) $line['id']] ?? 0) + (int) $line['qty'];
        }
        $variants = MenuItemVariant::with('menuItem')->whereIn('id', array_keys($qty))->get()->keyBy('id');
        $lines = [];
        foreach ($qty as $id => $count) {
            $variant = $variants->get($id);
            if (! $variant || ! $variant->available || ! $variant->menuItem?->available) {
                throw ValidationException::withMessages(['lines' => ($variant?->menuItem?->name ?? 'Un producto').' ya no está disponible. Quítalo de tu pedido.']);
            }
            if ($count > $limits['max_qty']) {
                throw ValidationException::withMessages(['lines' => 'Son hasta '.$limits['max_qty'].' de cada producto. Para más, escríbenos por WhatsApp.']);
            }
            $lines[] = ['variant_id' => $id, 'menu_item_id' => $variant->menu_item_id, 'qty' => $count, 'unit_price' => $variant->price];
        }

        return $lines;
    }

    /** /pedir/{key}: the menu with ordering, for one customer switched on in Clientes */
    public function partner(string $key, CafeSettings $settings): View
    {
        $customer = Customer::forOrderKey($key) ?? abort(404);

        return view('home', ['cafe' => $settings->all(), 'partner' => $customer]);
    }

    /** Their link opens like an app from the home screen (start_url = the link) */
    public function partnerManifest(string $key, SeoController $seo, CafeSettings $settings): JsonResponse
    {
        $customer = Customer::forOrderKey($key) ?? abort(404);

        return $seo->manifest($settings, route('order.partner', $customer->order_key, false));
    }

    public function show(string $token, CafeSettings $settings): View
    {
        $order = $this->find($token);

        return view('pedido.show', [
            'cafe' => $settings->all(),
            'order' => $order,
            'state' => $this->state($order),
            'pushKey' => WebPush::publicKey(),
            'pollSeconds' => (int) config('cafe.online.poll_seconds', 5),
        ]);
    }

    /** What the order's page polls every few seconds */
    public function status(string $token): JsonResponse
    {
        return response()->json($this->state($this->find($token)), 200, ['Cache-Control' => 'no-store']);
    }

    /** The customer changed their mind while the order is still Nuevo (not started) */
    public function cancel(Request $request, string $token): JsonResponse
    {
        if (! $request->isJson()) {
            return response()->json(['message' => 'Hazlo desde la página de tu pedido.'], 415);
        }
        $order = $this->find($token);
        if ($order->status !== 'nuevo') {
            return response()->json(['message' => 'Tu pedido ya está '.mb_strtolower(Order::CUSTOMER_STATUSES[$order->status]).': ya no se puede cancelar desde aquí. Escríbenos por WhatsApp.'] + $this->state($order), 409);
        }

        try {
            $order->cancel('El cliente lo canceló desde la página', null);
        } catch (LogicException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json($this->state($order->fresh(['items', 'promotions'])));
    }

    /** The customer said yes to avisos on this order's page */
    public function subscribe(Request $request, string $token): JsonResponse
    {
        $order = $this->find($token);
        if (! $request->isJson() || ! WebPush::configured()) {
            return response()->json(['message' => 'Los avisos no están disponibles.'], 422);
        }
        if ($order->pushSubscriptions()->count() >= 5) {
            return response()->json(['message' => 'Este pedido ya tiene avisos en varios teléfonos.'], 422);
        }
        $subscription = PushSubscription::fromBrowser((array) $request->input('subscription'), self::device($request));
        if (! $subscription) {
            return response()->json(['message' => 'Tu navegador no nos dio permiso para avisarte.'], 422);
        }
        $order->pushSubscriptions()->syncWithoutDetaching([$subscription->id]);

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request, string $token): JsonResponse
    {
        $order = $this->find($token);
        $endpoint = (string) $request->input('endpoint');
        $subscription = PushSubscription::where('endpoint_hash', PushSubscription::hashOf($endpoint))->first();
        if ($subscription) {
            $order->pushSubscriptions()->detach($subscription->id);
        }

        return response()->json(['ok' => true]);
    }

    /** "iPhone", "Android", "Computadora": shown to the staff next to their avisos */
    public static function device(Request $request): string
    {
        $agent = (string) $request->userAgent();

        return match (true) {
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iPhone',
            str_contains($agent, 'Android') => 'Android',
            default => 'Computadora',
        };
    }

    private function find(string $token): Order
    {
        return Order::with(['items', 'promotions'])->where('public_token', $token)->firstOrFail();
    }

    /** Everything the order's page shows, also as JSON for its updates */
    private function state(Order $order): array
    {
        $format = fn ($date) => $date?->locale('es')->isoFormat('h:mm a');

        return [
            'code' => $order->code,
            'status' => $order->status,
            'status_label' => Order::CUSTOMER_STATUSES[$order->status] ?? $order->status,
            'open' => $order->isOpen(),
            'can_cancel' => $order->status === 'nuevo',
            'name' => $order->customerLabel(),
            'items' => $order->items->map(fn ($item) => [
                'qty' => $item->qty,
                'name' => $item->name,
                'label' => $item->presentationLabel(),
                'total' => OrderTotals::format($item->gross()),
            ])->values()->all(),
            'discounts' => $order->promotions->map(fn ($promo) => [
                'name' => $promo->name,
                'amount' => '−'.OrderTotals::format($promo->amount),
            ])->values()->all(),
            'total' => OrderTotals::format($order->total),
            'paid' => $order->paymentStatus() === 'pagado',
            'cancel_reason' => $order->status === 'cancelado' ? $order->cancel_reason : null,
            'times' => [
                'nuevo' => $format($order->created_at),
                'listo' => $format($order->ready_at),
                'entregado' => $format($order->delivered_at),
                'cancelado' => $format($order->cancelled_at),
            ],
            'version' => $order->updated_at?->getTimestamp(),
        ];
    }
}
