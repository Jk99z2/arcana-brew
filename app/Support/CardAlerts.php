<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Order;
use App\Models\PushSubscription;
use App\Models\Reward;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

use function Illuminate\Support\defer;

/**
 * Avisos de Mi tarjeta (1.22.0): the customer's own purchases and free coffees, sent by
 * themselves (unlike promo avisos, which wait for «Avisar a clientes»). They go to the phones
 * where the customer turned avisos on in «Mi tarjeta», only while «Mis compras y café gratis»
 * is on (customers.alert_purchases), the card is valid (NIP not erased) and the customer is
 * active. Called by App\Support\Loyalty, the only writer of sellos and cupones:
 *
 * - A delivered order that earns sellos (panel, online, WhatsApp, a hand-priced thermos):
 *   «Registramos tu compra» with the sellos left. A canje (only the free line) earns no sello
 *   and sends nothing. Each order sends once: its sellos are given once (unique key).
 * - If that purchase completes a card, one aviso «¡Tu café gratis está listo!» replaces the
 *   purchase aviso, so the phone never shows two for the same purchase.
 * - Past purchases stamped from Lealtad («Sellos por compras anteriores», «Agregar sellos a
 *   mano»): one aviso for the whole batch, never one per order.
 * - Birthday coupon (1.23.0): «¡Feliz cumpleaños!» at 9:00, not when the coupon is issued at
 *   00:05, so no phone rings at midnight (birthdays(), daily schedule; also right away when
 *   the staff issue a missed day by hand during the day). Once per coupon: rewards.notified_at.
 * - Undoing sellos or canjes and cancelling send nothing.
 *
 * Sent after the database commits (nothing goes out for a purchase that was rolled back) and
 * after the response (defer), so saving an order never waits for Google's or Apple's servers.
 */
class CardAlerts
{
    /** A purchase aviso is still useful the same day; a free coffee one for a few days */
    public const PURCHASE_TTL = 43200;

    public const COUPON_TTL = 259200;

    /** A delivered order gave $stamps sellos and completed the cards of $issued */
    public static function purchase(Order $order, int $stamps, Collection $issued): void
    {
        if ($stamps < 1 || ! $order->customer_id || ! WebPush::configured()) {
            return;
        }

        self::afterCommit($order->customer_id, function (Customer $customer) use ($order, $stamps, $issued) {
            if ($issued->isNotEmpty()) {
                return self::couponMessage($customer, $issued, 'Completaste tu tarjeta con tu compra '.$order->code.'.');
            }

            return [
                'title' => 'Registramos tu compra',
                'body' => mb_strimwidth('Pedido '.$order->code.' · '.OrderTotals::format($order->total).' · '.self::stampsLabel($stamps).'. '.self::leftLabel($customer), 0, 180, '…'),
                'url' => route('card').'#compras',
                'tag' => 'compra-'.$order->code,
                'ttl' => self::PURCHASE_TTL,
            ];
        });
    }

    /** The staff added $stamps sellos for past purchases (stamped orders or by hand) */
    public static function stampsAdded(Customer $customer, int $stamps, Collection $issued): void
    {
        if ($stamps < 1 || ! WebPush::configured()) {
            return;
        }

        self::afterCommit($customer->id, function (Customer $customer) use ($stamps, $issued) {
            $what = 'Sumamos '.self::stampsLabel($stamps).' por compras anteriores.';
            if ($issued->isNotEmpty()) {
                return self::couponMessage($customer, $issued, $what);
            }

            return [
                'title' => 'Sumamos '.self::stampsLabel($stamps).' a tu tarjeta',
                'body' => 'Por compras anteriores. '.self::leftLabel($customer),
                'url' => route('card').'#sellos',
                'tag' => 'sellos-'.$customer->id.'-'.now()->timestamp,
                'ttl' => self::PURCHASE_TTL,
            ];
        });
    }

    /** A birthday coupon's aviso is sent from this hour of the day on (café's time zone) */
    public const BIRTHDAY_HOUR = 9;

    /** …and not after this one, so a coupon issued by hand at night waits for the morning */
    public const LAST_HOUR = 21;

    /**
     * Sends the aviso of the birthday coupons issued in the last 2 days that haven't had one
     * and can still be used. Each coupon is marked notified, with or without phones, so it's
     * announced once. Returns the number of customers who got it.
     */
    public static function birthdays(): int
    {
        if (! WebPush::configured()) {
            return 0;
        }

        $sent = 0;
        $coupons = Reward::query()
            ->where('type', 'birthday')
            ->whereNull('notified_at')
            ->where('created_at', '>=', now()->subDays(2))
            ->available()
            ->with('customer')
            ->get();

        foreach ($coupons as $reward) {
            // Claimed first, so two runs at the same moment never send it twice
            $claimed = Reward::whereKey($reward->id)->whereNull('notified_at')->update(['notified_at' => now()]);
            if ($claimed !== 1 || ! $reward->customer) {
                continue;
            }
            $phones = self::phones($reward->customer);
            if ($phones->isEmpty()) {
                continue;
            }

            $name = strtok(trim((string) $reward->customer->name), ' ') ?: null;
            $expiry = $reward->expires_at ? ' '.$reward->expiryLabel().'.' : '';
            self::sendLater($phones, [
                'title' => '¡Feliz cumpleaños'.($name ? ', '.mb_strimwidth($name, 0, 30, '…') : '').'!',
                'body' => 'Tu café de cumpleaños te espera. Pídelo en el mostrador y muestra tu código.'.$expiry,
                'url' => route('card').'#cupones',
                'tag' => 'cumple-'.$reward->id,
            ], self::PURCHASE_TTL);
            $sent++;
        }

        return $sent;
    }

    /** Daytime in the café's time zone, when a birthday aviso may go out right away */
    public static function daytime(): bool
    {
        $hour = (int) now()->timezone((string) config('app.timezone'))->format('G');

        return $hour >= self::BIRTHDAY_HOUR && $hour < self::LAST_HOUR;
    }

    /** The phones that get this customer's purchase avisos (none when they switched them off) */
    public static function phones(Customer $customer): Collection
    {
        if (! $customer->alert_purchases || ! $customer->active || ! $customer->hasCard()) {
            return collect();
        }

        return $customer->pushSubscriptions()->get();
    }

    /** "1 sello", "3 sellos" */
    public static function stampsLabel(int $stamps): string
    {
        return $stamps === 1 ? '1 sello' : $stamps.' sellos';
    }

    private static function leftLabel(Customer $customer): string
    {
        $progress = Loyalty::progress($customer);
        $left = $progress['needed'] - $progress['on_card'] + $progress['owed'];

        return ($left === 1 ? 'Te falta 1 sello' : 'Te faltan '.$left.' sellos').' para tu café gratis.';
    }

    private static function couponMessage(Customer $customer, Collection $issued, string $what): array
    {
        $issued = $issued->filter(fn (Reward $reward) => $reward->fresh()?->isAvailable());
        if ($issued->isEmpty()) {
            return [];
        }
        $first = $issued->first();
        $expiry = $first->expires_at ? ' '.$first->expiryLabel().'.' : '';

        return [
            'title' => $issued->count() === 1 ? '¡Tu café gratis está listo!' : '¡Tienes '.$issued->count().' cafés gratis listos!',
            'body' => mb_strimwidth($what.' Pídelo en el mostrador y muestra tu código.'.$expiry, 0, 180, '…'),
            'url' => route('card').'#cupones',
            'tag' => 'cafe-gratis-'.$first->id,
            'ttl' => self::COUPON_TTL,
        ];
    }

    /**
     * Builds the message once the change is committed (so it counts the sellos as they are)
     * and sends it after the response. $build returns the message, or [] for none.
     */
    private static function afterCommit(int $customerId, callable $build): void
    {
        DB::afterCommit(function () use ($customerId, $build) {
            $customer = Customer::find($customerId);
            if (! $customer) {
                return;
            }
            $phones = self::phones($customer);
            if ($phones->isEmpty()) {
                return;
            }
            $message = $build($customer);
            if ($message === []) {
                return;
            }
            $ttl = $message['ttl'];
            unset($message['ttl']);

            self::sendLater($phones, $message, $ttl);
        });
    }

    /** Sends $message to $phones after the response (or at the end of a console command) */
    private static function sendLater(Collection $phones, array $message, int $ttl): void
    {
        defer(function () use ($phones, $message, $ttl) {
            foreach ($phones as $phone) {
                /** @var PushSubscription $phone */
                WebPush::send($phone, $message, $ttl);
            }
        });
    }
}
