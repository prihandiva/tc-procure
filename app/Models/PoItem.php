<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Traits\HasAuditTrail;
use Database\Factories\PoItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $purchase_order_id
 * @property int|null $item_id
 * @property string $item_name
 * @property string $unit
 * @property float|string $qty_ordered
 * @property int $unit_price
 * @property-read int $subtotal
 * @property-read float $qty_delivered
 * @property-read float $qty_remaining
 */
class PoItem extends Model
{
    /** @use HasFactory<PoItemFactory> */
    use HasAuditTrail, HasFactory, SoftDeletes;

    protected $fillable = [
        'purchase_order_id',
        'item_id',
        'item_name',
        'unit',
        'qty_ordered',
        'unit_price',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'qty_ordered' => 'decimal:2',
            'unit_price' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return HasMany<DeliveryItem, $this>
     */
    public function deliveryItems(): HasMany
    {
        return $this->hasMany(DeliveryItem::class);
    }

    public function getSubtotalAttribute(): int
    {
        return (int) round(((float) $this->qty_ordered) * $this->unit_price);
    }

    /**
     * Confirmed quantity delivered for this PO item
     */
    public function getQtyDeliveredAttribute(): float
    {
        if ($this->relationLoaded('deliveryItems')) {
            return (float) $this->deliveryItems
                ->filter(fn (DeliveryItem $item) => $item->delivery?->status === DeliveryStatus::CONFIRMED)
                ->sum('qty_received');
        }

        return (float) $this->deliveryItems()
            ->whereHas('delivery', fn ($q) => $q->where('status', DeliveryStatus::CONFIRMED->value))
            ->sum('qty_received');
    }

    /**
     * Remaining quantity to be delivered
     */
    public function getQtyRemainingAttribute(): float
    {
        return max(0, ((float) $this->qty_ordered) - $this->qty_delivered);
    }
}
