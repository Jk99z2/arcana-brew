<?php

namespace App\Models;

use App\Support\Loyalty;
use App\Support\OrderTotals;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Cliente: a coworker (or anyone) who orders. Kept out of the Historial, like orders.
 * balance and owing_since are written only by App\Support\Ledger: balance > 0 is what they
 * owe on delivered orders, < 0 is money in their favor (a favor).
 *
 * Tarjeta de lealtad: a customer who signed up at /tarjeta logs in with phone + NIP (pin,
 * the «customer» guard). qr_token is what their QR holds. Sellos and cupones: App\Support\Loyalty.
 *
 * Pedidos en línea: only customers the staff switch on (online_ordering) can order from the
 * page, from their own link /pedir/{order_key} (App\Http\Controllers\OnlineOrderController).
 * That switch is also the «socio» privilege in «Mi tarjeta» (isPartner()).
 */
class Customer extends Model implements AuthenticatableContract
{
    use Authenticatable;

    public const MONTHS = [
        1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril', 5 => 'mayo', 6 => 'junio',
        7 => 'julio', 8 => 'agosto', 9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre',
    ];

    /** Days in each month, February with the 29th (birthdays) */
    public const MONTH_DAYS = [1 => 31, 2 => 29, 3 => 31, 4 => 30, 5 => 31, 6 => 30, 7 => 31, 8 => 31, 9 => 30, 10 => 31, 11 => 30, 12 => 31];

    protected $fillable = ['name', 'phone', 'area', 'credit_limit', 'notes', 'active', 'birth_day', 'birth_month', 'online_ordering'];

    protected $hidden = ['pin', 'remember_token', 'qr_token', 'order_key'];

    /** The NIP is the password of the «customer» guard */
    public function getAuthPasswordName(): string
    {
        return 'pin';
    }

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'credit_limit' => 'decimal:2',
            'balance' => 'decimal:2',
            'owing_since' => 'datetime',
            'birth_day' => 'integer',
            'birth_month' => 'integer',
            'pin' => 'hashed',
            'registered_at' => 'datetime',
            'online_ordering' => 'boolean',
            'alert_purchases' => 'boolean',
            'alert_promos' => 'boolean',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function stamps(): HasMany
    {
        return $this->hasMany(Stamp::class);
    }

    public function rewards(): HasMany
    {
        return $this->hasMany(Reward::class);
    }

    public function loyaltyLog(): HasMany
    {
        return $this->hasMany(LoyaltyLog::class);
    }

    /**
     * Phones where they turned on avisos in «Mi tarjeta»: their purchases and free coffees
     * (alert_purchases, App\Support\CardAlerts) and promotions (alert_promos, App\Support\PromoAlerts)
     */
    public function pushSubscriptions(): BelongsToMany
    {
        return $this->belongsToMany(PushSubscription::class)->withPivot('created_at');
    }

    /** Signed up at /tarjeta (and their NIP wasn't erased) */
    public function scopeWithCard(Builder $query): void
    {
        $query->whereNotNull('registered_at')->whereNotNull('pin');
    }

    public function scopeWithoutCard(Builder $query): void
    {
        $query->where(fn ($q) => $q->whereNull('registered_at')->orWhereNull('pin'));
    }

    /** Counts for card progress in lists: live_stamps, cards (free coffees earned), coupons (usable now) */
    public function scopeWithLoyalty(Builder $query): void
    {
        $query->withCount([
            'stamps as live_stamps' => fn ($q) => $q->whereNull('voided_at'),
            'rewards as cards' => fn ($q) => $q->where('type', 'free_coffee')->whereNull('voided_at'),
            'rewards as coupons' => fn ($q) => $q->available(),
        ]);
    }

    /** Can order from the page right now: switched on in Clientes and active */
    public function canOrderOnline(): bool
    {
        return $this->online_ordering && $this->active !== false && filled($this->order_key);
    }

    /**
     * Privilegio de socio: a work partner switched on in Clientes («Puede pedir en línea»).
     * In «Mi tarjeta» a socio also orders and sees the promotions marked for socios.
     */
    public function isPartner(): bool
    {
        return $this->canOrderOnline();
    }

    public function scopeOrderingOnline(Builder $query): void
    {
        $query->where('online_ordering', true)->where('active', true)->whereNotNull('order_key');
    }

    /** The customer whose link this is, if it works right now */
    public static function forOrderKey(mixed $key): ?self
    {
        if (! is_string($key) || ! preg_match('/^[A-Za-z0-9]{32,48}$/', $key)) {
            return null;
        }

        return self::orderingOnline()->where('order_key', $key)->first();
    }

    /** Their private link to order from the page, or null while they can't */
    public function orderUrl(): ?string
    {
        return $this->canOrderOnline() ? route('order.partner', $this->order_key) : null;
    }

    /** «Cambiar liga»: the old link stops working at once */
    public function renewOrderKey(): void
    {
        $this->forceFill(['order_key' => self::newOrderKey()])->save();
    }

    /** 40 random characters (letters and digits) */
    public static function newOrderKey(): string
    {
        do {
            $key = Str::random(40);
        } while (self::where('order_key', $key)->exists());

        return $key;
    }

    /** "3 de 10 · 1 cupón", with the counts of scopeWithLoyalty */
    public function loyaltyLabel(): string
    {
        $p = Loyalty::progressFromCounts((int) $this->live_stamps, (int) $this->cards);
        $coupons = (int) $this->coupons;

        return $p['on_card'].' de '.$p['needed'].($coupons > 0 ? ' · '.($coupons === 1 ? '1 cupón' : $coupons.' cupones') : '');
    }

    public function hasCard(): bool
    {
        return $this->registered_at !== null && $this->pin !== null;
    }

    /** "14 de febrero", or null */
    public function birthdayLabel(): ?string
    {
        return $this->birth_day && $this->birth_month ? $this->birth_day.' de '.self::MONTHS[$this->birth_month] : null;
    }

    public static function validBirthday(mixed $day, mixed $month): bool
    {
        $day = filter_var($day, FILTER_VALIDATE_INT);
        $month = filter_var($month, FILTER_VALIDATE_INT);

        return $month !== false && $day !== false && isset(self::MONTH_DAYS[$month]) && $day >= 1 && $day <= self::MONTH_DAYS[$month];
    }

    /**
     * 10 digits for a Mexican number («314 123 4567», «+52 1 314 123 4567» → 3141234567).
     * Anything else keeps its digits; empty is null.
     */
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '') {
            return null;
        }
        if (strlen($digits) === 13 && str_starts_with($digits, '521')) {
            return substr($digits, 3);
        }
        if (strlen($digits) === 12 && str_starts_with($digits, '52')) {
            return substr($digits, 2);
        }

        return $digits;
    }

    /** "314 123 4567" */
    public function phoneLabel(): string
    {
        $p = (string) $this->phone;

        return strlen($p) === 10 ? substr($p, 0, 3).' '.substr($p, 3, 3).' '.substr($p, 6) : $p;
    }

    public function owes(): bool
    {
        return OrderTotals::cents($this->balance) > 0;
    }

    /** "Debe $120", "$30 a favor" or "Al corriente" */
    public function balanceLabel(): string
    {
        $cents = OrderTotals::cents($this->balance);

        return match (true) {
            $cents > 0 => 'Debe '.OrderTotals::format($this->balance),
            $cents < 0 => OrderTotals::format(-$cents / 100).' a favor',
            default => 'Al corriente',
        };
    }

    /** "Ana López · Contabilidad" */
    public function label(): string
    {
        return $this->area ? "{$this->name} · {$this->area}" : $this->name;
    }

    protected static function booted(): void
    {
        // Orders keep the name they were taken with; a renamed customer only changes new ones
        static::saving(function (Customer $customer) {
            $customer->name = trim((string) $customer->name);
            $customer->area = filled($customer->area) ? trim($customer->area) : null;
            $customer->phone = self::normalizePhone($customer->phone);
            $customer->credit_limit = filled($customer->credit_limit) && $customer->credit_limit > 0 ? $customer->credit_limit : null;
            if (! self::validBirthday($customer->birth_day, $customer->birth_month)) {
                $customer->birth_day = null;
                $customer->birth_month = null;
            }
            // Switched on for the first time: their link is made now
            if ($customer->online_ordering && blank($customer->order_key)) {
                $customer->order_key = self::newOrderKey();
            }
        });

        // Birthday changed by the staff (customers can't change it): logged with who and when
        static::updated(function (Customer $customer) {
            if ($customer->wasChanged(['birth_day', 'birth_month']) && $customer->getOriginal('birth_month')) {
                $before = $customer->getOriginal('birth_day').' de '.self::MONTHS[$customer->getOriginal('birth_month')];
                Loyalty::log($customer->id, auth('web')->id(), 'birthday_changed', [
                    'details' => 'Antes: '.$before.'. Ahora: '.($customer->birthdayLabel() ?? 'sin fecha'),
                ]);
            }
        });

        // Every customer gets a QR token, so a card can be shown or added to a wallet later
        static::creating(function (Customer $customer) {
            $customer->qr_token ??= self::newQrToken();
        });
    }

    /** 64 random characters (letters and digits) */
    public static function newQrToken(): string
    {
        do {
            $token = Str::random(64);
        } while (self::where('qr_token', $token)->exists());

        return $token;
    }
}
