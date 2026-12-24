<?php

namespace App\Models;

use App\Support\OrderTotals;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Renglón de un pedido: a copy of the product and presentación with the price and cost of
 * that moment. unit_price can be edited by hand (a thermo is recorded as the bottle or cup
 * item at the thermo price); list_price keeps the menu price it was added at. discount is what
 * promociones took off the line; line_total = qty × unit_price − discount.
 */
class OrderItem extends Model
{
    protected $fillable = [
        'order_id', 'menu_item_variant_id', 'name', 'temperature', 'container',
        'qty', 'list_price', 'unit_price', 'unit_cost', 'discount', 'line_total', 'sort',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'list_price' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'unit_cost' => 'decimal:2',
            'discount' => 'decimal:2',
            'line_total' => 'decimal:2',
            'sort' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(MenuItemVariant::class, 'menu_item_variant_id');
    }

    /** "Botella fría" (empty for an item without presentación) */
    public function presentationLabel(): string
    {
        return $this->container ? MenuItemVariant::label($this->container, $this->temperature) : '';
    }

    /** "2 × Latte vainilla · Vaso frío" */
    public function summary(): string
    {
        $label = $this->presentationLabel();

        return $this->qty.' × '.$this->name.($label !== '' ? ' · '.$label : '');
    }

    /** qty × unit_price, before promotions */
    public function gross(): string
    {
        return OrderTotals::line($this->qty, $this->unit_price);
    }

    /** True when the price charged isn't the menu price it was added at */
    public function priceEdited(): bool
    {
        return $this->list_price !== null && ! OrderTotals::same($this->list_price, $this->unit_price);
    }
}
