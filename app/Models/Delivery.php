<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Traits\BelongsToVendor;
use App\Traits\HasAuditTrail;
use Carbon\CarbonInterface;
use Database\Factories\DeliveryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $code
 * @property int $purchase_order_id
 * @property int $vendor_id
 * @property CarbonInterface|null $delivery_date
 * @property string|null $vendor_do_number
 * @property DeliveryStatus $status
 * @property string|null $reject_reason
 * @property string|null $notes
 * @property-read Vendor|null $vendor
 * @property-read PurchaseOrder|null $purchaseOrder
 * @property-read float $total_qty_sent
 * @property-read float $total_qty_received
 * @property-read int $total_amount_received
 */
class Delivery extends Model
{
    /** @use HasFactory<DeliveryFactory> */
    use BelongsToVendor, HasAuditTrail, HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'purchase_order_id',
        'vendor_id',
        'delivery_date',
        'vendor_do_number',
        'status',
        'reject_reason',
        'submitted_by',
        'confirmed_by',
        'confirmed_at',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'delivery_date' => 'date',
            'status' => DeliveryStatus::class,
            'confirmed_at' => 'datetime',
        ];
    }

    public function getDeliveryCodeAttribute(): string
    {
        return $this->code;
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return HasMany<DeliveryItem, $this>
     */
    public function deliveryItems(): HasMany
    {
        return $this->hasMany(DeliveryItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /**
     * @return MorphMany<Document, $this>
     */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function isConfirmed(): bool
    {
        return $this->status === DeliveryStatus::CONFIRMED;
    }

    public function isSubmitted(): bool
    {
        return $this->status === DeliveryStatus::SUBMITTED;
    }

    public function isRejected(): bool
    {
        return $this->status === DeliveryStatus::REJECTED;
    }

    public function getTotalQtySentAttribute(): float
    {
        return (float) $this->deliveryItems->sum('qty_sent');
    }

    public function getTotalQtyReceivedAttribute(): float
    {
        return (float) $this->deliveryItems->sum('qty_received');
    }

    public function hasDiscrepancy(): bool
    {
        return $this->deliveryItems->contains(function ($item) {
            return $item->qty_received !== null && (float) $item->qty_received !== (float) $item->qty_sent;
        });
    }

    public function isFullyInvoiced(): bool
    {
        return $this->deliveryItems->isNotEmpty()
            && $this->deliveryItems->every(fn (DeliveryItem $item) => (bool) $item->is_invoiced);
    }

    /**
     * Suggest default delivery/DO code pre-filled directly from the Purchase Order number.
     * Multiple deliveries for the same PO are allowed to share the PO number; uniqueness lives on `id`.
     */
    public static function suggestCodeForPo(PurchaseOrder $po): string
    {
        return trim($po->po_number);
    }
}
