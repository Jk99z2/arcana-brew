<?php

namespace App\Support;

use App\Models\Order;
use App\Models\PushSubscription;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

use function Illuminate\Support\defer;

/**
 * Avisos al celular about orders (App\Support\WebPush). Sent after the response, so marking
 * an order Listo in the admin never waits for Google's or Apple's servers.
 *
 * - Staff phones (push_subscriptions.user_id): «Pedido nuevo» for an order placed from the
 *   page, and when a customer cancels one.
 * - The customer's phones (the order's pushSubscriptions): Listo, Cancelado, and a change of
 *   the products or the total while it's open. Received and Entregado need no aviso: the
 *   customer is on the page or at the counter.
 */
class OrderAlerts
{
    public static function orderSaved(Order $order): void
    {
        if (! WebPush::configured() || $order->source !== 'web') {
            return;
        }

        if (! $order->wasRecentlyCreated && $order->wasChanged('status')) {
            match ($order->status) {
                'listo' => self::toCustomer($order, '¡Tu pedido está listo!', 'Pasa por él cuando quieras. Código '.$order->code.'.'),
                'cancelado' => $order->cancelled_by === null
                    ? self::toStaff($order, 'Cancelaron el pedido '.$order->code, $order->customerLabel().' lo canceló desde la página.')
                    : self::toCustomer($order, 'Tu pedido se canceló', filled($order->cancel_reason) ? 'Motivo: '.$order->cancel_reason : 'Escríbenos si tienes dudas.'),
                default => null,
            };
        }
    }

    /** A customer just placed $order from the page (called once its lines are saved) */
    public static function newOnlineOrder(Order $order): void
    {
        if (WebPush::configured()) {
            self::toStaff($order, 'Pedido nuevo '.$order->code,
                $order->customerLabel().' · '.OrderTotals::format($order->total).' · '.$order->summary());
        }
    }

    /** The staff changed the products or the total of an open order (OrderBook) */
    public static function orderEdited(Order $order): void
    {
        if (WebPush::configured() && $order->isOnline() && $order->isOpen()) {
            self::toCustomer($order, 'Cambiamos tu pedido', 'Ahora es de '.OrderTotals::format($order->total).'. Toca para ver cómo quedó.');
        }
    }

    public static function toCustomer(Order $order, string $title, string $body): void
    {
        $subscriptions = $order->pushSubscriptions()->get();
        $message = [
            'title' => $title,
            'body' => $body,
            'url' => $order->trackingUrl(),
            'tag' => 'pedido-'.$order->code,
        ];
        self::sendLater($subscriptions, $message);
    }

    public static function toStaff(Order $order, string $title, string $body): void
    {
        $subscriptions = PushSubscription::whereNotNull('user_id')->get();
        $message = [
            'title' => $title,
            'body' => mb_strimwidth($body, 0, 180, '…'),
            'url' => route('filament.admin.resources.pedidos.view', $order),
            'tag' => 'admin-pedido-'.$order->code,
        ];
        // Kept a short while: an aviso about a new order is useless an hour later
        self::sendLater($subscriptions, $message, 600);
    }

    /** One test aviso to the phone that just turned them on */
    public static function test(PushSubscription $subscription, string $url): string
    {
        return WebPush::send($subscription, [
            'title' => 'Avisos activados',
            'body' => 'Así te vamos a avisar de cada pedido nuevo.',
            'url' => $url,
            'tag' => 'prueba',
        ], 300);
    }

    private static function sendLater(Collection $subscriptions, array $message, int $ttl = 3600): void
    {
        if ($subscriptions->isEmpty()) {
            return;
        }
        defer(function () use ($subscriptions, $message, $ttl) {
            foreach ($subscriptions as $subscription) {
                WebPush::send($subscription, $message, $ttl);
            }
        });
    }

    /**
     * Daily clean-up: orders closed for 2 days stop being followed, and a customer's phone that
     * follows nothing any more is forgotten. Staff phones, and phones with promo avisos on
     * («Mi tarjeta»), stay until they turn avisos off.
     */
    public static function prune(): int
    {
        $closed = Order::whereNotIn('status', Order::OPEN)->where('updated_at', '<', now()->subDays(2))->select('id');
        DB::table('order_push_subscription')->whereIn('order_id', $closed)->delete();

        return PushSubscription::whereNull('user_id')->whereDoesntHave('orders')->whereDoesntHave('customers')
            ->where('updated_at', '<', now()->subDay())->delete();
    }
}
