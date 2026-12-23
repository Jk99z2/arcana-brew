<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bitácora de la tarjeta: who undid a sello or a canje, reset a NIP or changed a birthday. */
class LoyaltyLog extends Model
{
    public const UPDATED_AT = null;

    public const ACTIONS = [
        'stamp_voided' => 'Sello deshecho',
        'manual_stamps' => 'Compras agregadas a mano',
        'past_orders_stamped' => 'Sellos de pedidos anteriores',
        'reward_redeemed' => 'Cupón canjeado',
        'redemption_undone' => 'Canje deshecho',
        'reward_voided' => 'Cupón anulado',
        'birthday_changed' => 'Cumpleaños cambiado',
        'pin_reset' => 'NIP borrado',
        'card_linked' => 'Tarjeta creada sobre un cliente existente',
    ];

    protected $table = 'loyalty_log';

    protected $fillable = ['customer_id', 'user_id', 'action', 'stamp_id', 'reward_id', 'order_id', 'details'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }
}
