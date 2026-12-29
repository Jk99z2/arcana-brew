<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Promotion;
use App\Models\PushSubscription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use LogicException;

use function Illuminate\Support\defer;

/**
 * Avisos de promociones: the staff send one from Promociones («Avisar a clientes») and it
 * goes to the phones where customers turned promo avisos on in «Mi tarjeta». Never sent by
 * itself: creating or switching on a promotion sends nothing until someone presses the button.
 *
 * Who gets it follows the promotion's audience: «Todos los clientes con tarjeta» or
 * «Solo socios». A customer whose NIP was erased, or who was switched off, gets nothing.
 */
class PromoAlerts
{
    /** Phones per customer: enough for a phone and a computer, not for a whole office */
    public const MAX_PHONES = 5;

    /** Customers who would get $promotion's aviso (with at least one phone) */
    public static function customers(Promotion $promotion): Builder
    {
        return Customer::query()
            ->withCard()
            ->where('active', true)
            ->where('alert_promos', true)
            ->when($promotion->audience === 'partners', fn (Builder $q) => $q->orderingOnline())
            ->whereHas('pushSubscriptions');
    }

    /** Their phones, each once (two customers may share one) */
    public static function phones(Promotion $promotion): Collection
    {
        return PushSubscription::whereHas('customers', fn (Builder $q) => $q->whereIn('customers.id', self::customers($promotion)->select('customers.id')))
            ->get();
    }

    /** Why the aviso can't go out now, or null when it can */
    public static function blocker(Promotion $promotion): ?string
    {
        return match (true) {
            ! WebPush::configured() => 'Los avisos al celular no están configurados en el servidor.',
            $promotion->audience === null => 'Primero elige en «Quién la ve» a qué clientes se muestra.',
            ! in_array($promotion->status(), ['now', 'today', 'scheduled'], true) => 'Esta promoción está '.mb_strtolower(Promotion::STATUSES[$promotion->status()] ?? 'apagada').'.',
            default => null,
        };
    }

    /** What the phone shows */
    public static function message(Promotion $promotion): array
    {
        $body = $promotion->summary().' en '.mb_strtolower($promotion->itemsLabel()).' · '.$promotion->whenLabel();
        if ($promotion->isCoupon()) {
            $body .= ' · Código '.$promotion->code;
        }

        return [
            'title' => mb_strimwidth($promotion->name, 0, 80, '…'),
            'body' => mb_strimwidth($body, 0, 180, '…'),
            'url' => route('card').'#promos',
            'tag' => 'promo-'.$promotion->id,
        ];
    }

    /**
     * Sends $promotion's aviso (after the response) and remembers when.
     *
     * @return array{customers: int, phones: int}
     */
    public static function announce(Promotion $promotion): array
    {
        if ($reason = self::blocker($promotion)) {
            throw new LogicException($reason);
        }

        $customers = self::customers($promotion)->count();
        $phones = self::phones($promotion);
        $message = self::message($promotion);

        if ($phones->isNotEmpty()) {
            // A promo aviso is still good for a day; after that the phone drops it
            defer(function () use ($phones, $message) {
                foreach ($phones as $phone) {
                    WebPush::send($phone, $message, 86400);
                }
            });
        }

        $promotion->forceFill(['announced_at' => now()])->saveQuietly();

        return ['customers' => $customers, 'phones' => $phones->count()];
    }
}
