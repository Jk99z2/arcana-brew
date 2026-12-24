<?php

namespace App\Models;

use App\Support\Ledger;
use App\Support\Loyalty;
use App\Support\OrderAlerts;
use App\Support\OrderCode;
use App\Support\OrderTotals;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Pedido, recorded in the admin. Status: nuevo → listo → entregado, or cancelado (with a reason).
 * Orders are never deleted. A sale counts on the day it was delivered (delivered_at).
 * total is what the customer pays, after promociones (discount, order_promotions).
 * Payment is separate from the status: paid is the sum of its allocations (App\Support\Ledger),
 * and paymentStatus() says Pagado, Parcial or Pendiente.
 */
class Order extends Model
{
    public const STATUSES = ['nuevo' => 'Nuevo', 'listo' => 'Listo', 'entregado' => 'Entregado', 'cancelado' => 'Cancelado'];

    public const STATUS_COLORS = ['nuevo' => 'info', 'listo' => 'warning', 'entregado' => 'success', 'cancelado' => 'gray'];

    /** Still to prepare or deliver: can be edited */
    public const OPEN = ['nuevo', 'listo'];

    public const SOURCES = ['panel' => 'En persona', 'whatsapp' => 'WhatsApp', 'web' => 'En línea'];

    /** What the customer reads on /pedido/{token} for each status */
    public const CUSTOMER_STATUSES = [
        'nuevo' => 'Recibido',
        'listo' => 'Listo para recoger',
        'entregado' => 'Entregado',
        'cancelado' => 'Cancelado',
    ];

    public const PAYMENT_STATUSES = ['pagado' => 'Pagado', 'parcial' => 'Parcial', 'pendiente' => 'Pendiente'];

    protected $fillable = ['code', 'customer_id', 'customer_name', 'customer_phone', 'source', 'status', 'total', 'notes', 'created_by', 'coupon_code', 'promos_off'];

    protected $hidden = ['public_token'];

    protected $attributes = ['status' => 'nuevo', 'source' => 'panel', 'total' => 0, 'paid' => 0, 'discount' => 0, 'promos_off' => false];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'paid' => 'decimal:2',
            'discount' => 'decimal:2',
            'promos_off' => 'boolean',
            'ready_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'seen_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('sort')->orderBy('id');
    }

    /** Promociones this order got (App\Support\Promotions), with what each took off */
    public function promotions(): HasMany
    {
        return $this->hasMany(OrderPromotion::class)->orderBy('id');
    }

    /** Before promotions: what the lines cost at the prices charged */
    public function subtotal(): string
    {
        return OrderTotals::money(OrderTotals::cents($this->total) + OrderTotals::cents($this->discount));
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Sellos de la tarjeta de lealtad this order earned (voided ones included) */
    public function stamps(): HasMany
    {
        return $this->hasMany(Stamp::class);
    }

    /** Phones following this order (avisos to the customer) */
    public function pushSubscriptions(): BelongsToMany
    {
        return $this->belongsToMany(PushSubscription::class);
    }

    /** Placed by the customer from the menu page (Pedidos en línea) */
    public function isOnline(): bool
    {
        return $this->source === 'web' && $this->public_token !== null;
    }

    /** Where the customer follows the order; null for orders taken in the admin */
    public function trackingUrl(): ?string
    {
        return $this->public_token ? route('order.show', $this->public_token) : null;
    }

    /** "314 123 4567" */
    public function phoneLabel(): ?string
    {
        $p = (string) $this->customer_phone;

        return $p === '' ? null : (strlen($p) === 10 ? substr($p, 0, 3).' '.substr($p, 3, 3).' '.substr($p, 6) : $p);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    /** Orders that count as sales (delivered, not cancelled) */
    public function scopeSold(Builder $query): void
    {
        $query->where('status', 'entregado');
    }

    /** Delivered and not fully paid: what the partners still have to collect */
    public function scopeToCollect(Builder $query): void
    {
        $query->where('status', 'entregado')->whereColumn('paid', '<', 'total');
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', self::OPEN);
    }

    /** Avisos de pedidos: online orders nobody on the team has looked at yet */
    public function scopeUnseen(Builder $query): void
    {
        $query->where('source', 'web')->whereNull('seen_at');
    }

    /**
     * Seen by $userId (Avisos de pedidos, or opening the order). Written straight to the table:
     * it isn't a change to the order, so no Historial, cobros, sellos or avisos, and updated_at
     * stays as it was. Returns how many were still unseen.
     */
    public static function markSeen(iterable|int $ids, ?int $userId): int
    {
        return self::query()->whereKey(is_int($ids) ? [$ids] : collect($ids)->all())
            ->whereNull('seen_at')
            ->toBase()
            ->update(['seen_at' => now(), 'seen_by' => $userId]);
    }

    public function seer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seen_by');
    }

    /** Taken today (app time zone) */
    public function scopeToday(Builder $query): void
    {
        $query->whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()]);
    }

    /** Still to pay, as a decimal string ("0.00" when paid or cancelled) */
    public function remaining(): string
    {
        if ($this->status === 'cancelado') {
            return '0.00';
        }

        return OrderTotals::money(max(0, OrderTotals::cents($this->total) - OrderTotals::cents($this->paid)));
    }

    /** pagado | parcial | pendiente, or null for a cancelled order */
    public function paymentStatus(): ?string
    {
        if ($this->status === 'cancelado') {
            return null;
        }
        $paid = OrderTotals::cents($this->paid);

        return match (true) {
            $paid >= OrderTotals::cents($this->total) => 'pagado',
            $paid > 0 => 'parcial',
            default => 'pendiente',
        };
    }

    /** Badge color: an unpaid delivered order is the one to collect */
    public function paymentColor(): string
    {
        return match ($this->paymentStatus()) {
            'pagado' => 'success',
            'parcial' => 'warning',
            'pendiente' => $this->status === 'entregado' ? 'danger' : 'gray',
            default => 'gray',
        };
    }

    /** "Pagado", "Parcial · falta $20", "Pendiente" */
    public function paymentLabel(): string
    {
        $status = $this->paymentStatus();
        if ($status === null) {
            return '—';
        }

        return self::PAYMENT_STATUSES[$status].($status === 'parcial' ? ' · falta '.OrderTotals::format($this->remaining()) : '');
    }

    /** "Ana López", or "Sin nombre" for a counter sale */
    public function customerLabel(): string
    {
        return filled($this->customer_name) ? $this->customer_name : 'Sin nombre';
    }

    /** "2 × Latte vainilla · Vaso frío, 1 × Americano · Vaso frío" */
    public function summary(): string
    {
        return $this->items->map->summary()->implode(', ');
    }

    public function markReady(): void
    {
        $this->assertOpen();
        $this->status = 'listo';
        $this->ready_at = now();
        $this->save();
    }

    public function markDelivered(): void
    {
        $this->assertOpen();
        $this->status = 'entregado';
        $this->delivered_at = now();
        $this->save();
    }

    public function cancel(string $reason, ?int $userId): void
    {
        if ($this->status === 'cancelado') {
            throw new LogicException('El pedido ya está cancelado.');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new LogicException('Escribe el motivo de la cancelación.');
        }

        $this->status = 'cancelado';
        $this->cancelled_at = now();
        $this->cancelled_by = $userId;
        $this->cancel_reason = mb_substr($reason, 0, 255);
        $this->save();
    }

    private function assertOpen(): void
    {
        if (! $this->isOpen()) {
            throw new LogicException('El pedido ya está '.mb_strtolower(self::STATUSES[$this->status] ?? $this->status).'.');
        }
    }

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            $order->code ??= OrderCode::generate();
            $order->created_by ??= auth()->id();
        });

        // Total, status or customer changed: spread the customer's cobros again
        static::saved(function (Order $order) {
            if ($order->wasRecentlyCreated || $order->wasChanged(['total', 'status', 'customer_id'])) {
                $before = $order->wasChanged('customer_id') ? $order->getOriginal('customer_id') : null;
                Ledger::rebalanceOrder($order);
                if ($before) {
                    Ledger::rebalanceCustomer((int) $before);
                }
            }

            // Tarjeta de lealtad: delivered → sellos; cancelled → sellos undone, canjes released
            Loyalty::orderSaved($order);

            // Avisos al celular: «Pedido nuevo» to the staff, status changes to the customer
            OrderAlerts::orderSaved($order);
        });
    }
}
