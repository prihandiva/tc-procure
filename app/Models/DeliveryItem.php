<?php

namespace App\Models;

use App\Traits\HasAuditTrail;
use Carbon\CarbonInterface;
use Database\Factories\DeliveryItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $delivery_id
 * @property int $po_item_id
 * @property float|string $qty_sent
 * @property float|string|null $qty_received
 * @property string|null $training_name
 * @property CarbonInterface|null $needed_date
 * @property string|null $variant_note
 * @property bool $is_invoiced
 * @property-read int $subtotal_sent
 * @property-read int $subtotal_received
 * @property-read float $difference
 */
class DeliveryItem extends Model
{
    /** @use HasFactory<DeliveryItemFactory> */
    use HasAuditTrail, HasFactory, SoftDeletes;

    protected $fillable = [
        'delivery_id',
        'po_item_id',
        'qty_sent',
        'qty_received',
        'training_name',
        'needed_date',
        'variant_note',
        'is_invoiced',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'qty_sent' => 'decimal:2',
            'qty_received' => 'decimal:2',
            'needed_date' => 'date',
            'is_invoiced' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Delivery, $this>
     */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    /**
     * @return BelongsTo<PoItem, $this>
     */
    public function poItem(): BelongsTo
    {
        return $this->belongsTo(PoItem::class);
    }

    /**
     * @return HasOne<InvoiceLine, $this>
     */
    public function invoiceLine(): HasOne
    {
        return $this->hasOne(InvoiceLine::class);
    }

    public function hasDifference(): bool
    {
        return $this->qty_received !== null && (float) $this->qty_received !== (float) $this->qty_sent;
    }

    public function getDifferenceAttribute(): float
    {
        if ($this->qty_received === null) {
            return 0.0;
        }

        return (float) $this->qty_received - (float) $this->qty_sent;
    }
}
