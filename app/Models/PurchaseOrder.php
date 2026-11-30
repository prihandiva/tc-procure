<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PoStatus;
use App\Enums\PoType;
use App\Traits\BelongsToVendor;
use App\Traits\HasAuditTrail;
use Carbon\CarbonInterface;
use Database\Factories\PurchaseOrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $po_number
 * @property PoType $type
 * @property int $vendor_id
 * @property CarbonInterface|null $po_date
 * @property PoStatus $status
 * @property string|null $notes
 * @property-read Vendor|null $vendor
 * @property-read int $total_amount
 * @property-read int $total_amount_ordered
 * @property-read int $total_amount_delivered
 * @property-read int $total_amount_remaining
 * @property-read int $total_amount_invoiced
 * @property-read int $total_amount_uninvoiced
 * @property-read int $total_amount_paid
 * @property-read int $total_amount_unpaid
 * @property-read float $total_qty_ordered
 * @property-read float $total_qty_delivered
 * @property-read float $total_qty_remaining
 * @property-read bool $is_delivery_completed
 * @property-read bool $is_paid_in_full
 */
class PurchaseOrder extends Model
{
    /** @use HasFactory<PurchaseOrderFactory> */
    use BelongsToVendor, HasAuditTrail, HasFactory, SoftDeletes;

    protected $fillable = [
        'po_number',
        'type',
        'vendor_id',
        'po_date',
        'status',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => PoType::class,
            'status' => PoStatus::class,
            'po_date' => 'date',
        ];
    }

    /**
     * @return HasMany<PoItem, $this>
     */
    public function poItems(): HasMany
    {
        return $this->hasMany(PoItem::class);
    }

    /**
     * @return HasMany<Delivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * @return MorphMany<Document, $this>
     */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /**
     * Total amount calculated from PO items (ordered_qty * unit_price)
     */
    public function getTotalAmountAttribute(): int
    {
        return (int) $this->poItems->sum(fn ($item) => $item->subtotal);
    }

    /**
     * Total quantity ordered across all items
     */
    public function getTotalQtyOrderedAttribute(): float
    {
        return (float) $this->poItems->sum('qty_ordered');
    }

    /**
     * Total confirmed delivered quantity
     */
    public function getTotalQtyDeliveredAttribute(): float
    {
        return (float) $this->poItems->sum('qty_delivered');
    }

    /**
     * Total remaining quantity yet to be delivered
     */
    public function getTotalQtyRemainingAttribute(): float
    {
        return max(0, $this->total_qty_ordered - $this->total_qty_delivered);
    }

    /**
     * Total amount ordered in Rupiah
     */
    public function getTotalAmountOrderedAttribute(): int
    {
        return $this->total_amount;
    }

    /**
     * Total amount confirmed delivered in Rupiah
     */
    public function getTotalAmountDeliveredAttribute(): int
    {
        return (int) $this->poItems->sum(function ($item) {
            return (int) round($item->qty_delivered * $item->unit_price);
        });
    }

    /**
     * Alias for total_amount_delivered
     */
    public function getDeliveredAmountAttribute(): int
    {
        return $this->total_amount_delivered;
    }

    /**
     * Total amount remaining to be delivered in Rupiah
     */
    public function getTotalAmountRemainingAttribute(): int
    {
        return max(0, $this->total_amount_ordered - $this->total_amount_delivered);
    }

    /**
     * Alias for total_amount_remaining
     */
    public function getRemainingAmountAttribute(): int
    {
        return $this->total_amount_remaining;
    }

    /**
     * Total amount of active invoices in Rupiah
     */
    public function getTotalAmountInvoicedAttribute(): int
    {
        if ($this->relationLoaded('invoices')) {
            return (int) $this->invoices
                ->reject(fn (Invoice $invoice) => in_array($invoice->status, [InvoiceStatus::REJECTED, InvoiceStatus::VOID], true))
                ->sum('total_amount');
        }

        return (int) $this->invoices()
            ->whereNotIn('status', [InvoiceStatus::REJECTED->value, InvoiceStatus::VOID->value])
            ->sum('total_amount');
    }

    /**
     * Amount delivered but not yet invoiced in Rupiah
     */
    public function getTotalAmountUninvoicedAttribute(): int
    {
        return max(0, $this->total_amount_delivered - $this->total_amount_invoiced);
    }

    /**
     * Total amount paid in Rupiah
     */
    public function getTotalAmountPaidAttribute(): int
    {
        $invoices = $this->relationLoaded('invoices')
            ? $this->invoices->reject(fn (Invoice $invoice) => in_array($invoice->status, [InvoiceStatus::REJECTED, InvoiceStatus::VOID], true))
            : $this->invoices()
                ->whereNotIn('status', [InvoiceStatus::REJECTED->value, InvoiceStatus::VOID->value])
                ->get();

        return (int) $invoices->sum(fn (Invoice $invoice) => $invoice->effective_paid_amount);
    }

    /**
     * Total amount invoiced but not yet paid in Rupiah
     */
    public function getTotalAmountUnpaidAttribute(): int
    {
        return max(0, $this->total_amount_invoiced - $this->total_amount_paid);
    }

    /**
     * Check if all ordered items have been delivered
     */
    public function getIsDeliveryCompletedAttribute(): bool
    {
        return $this->total_qty_ordered > 0 && $this->total_qty_remaining <= 0;
    }

    /**
     * Check if all active invoices are paid
     */
    public function getIsPaidInFullAttribute(): bool
    {
        $activeInvoices = $this->relationLoaded('invoices')
            ? $this->invoices->reject(fn (Invoice $invoice) => in_array($invoice->status, [InvoiceStatus::REJECTED, InvoiceStatus::VOID], true))
            : $this->invoices()
                ->whereNotIn('status', [InvoiceStatus::REJECTED->value, InvoiceStatus::VOID->value])
                ->get();

        return $activeInvoices->isNotEmpty()
            && $activeInvoices->every(fn (Invoice $invoice) => $invoice->status === InvoiceStatus::PAID);
    }

    /**
     * Automatically mark active PO as completed once all items are confirmed delivered,
     * no uninvoiced confirmed delivery items remain, and all active invoices are paid.
     */
    public function markCompletedIfEligible(): bool
    {
        if ($this->status !== PoStatus::ACTIVE) {
            return false;
        }

        $this->load(['poItems.deliveryItems.delivery', 'invoices']);

        if (! $this->is_delivery_completed || ! $this->is_paid_in_full) {
            return false;
        }

        $hasPendingDelivery = $this->deliveries()
            ->where('status', DeliveryStatus::SUBMITTED->value)
            ->exists();

        if ($hasPendingDelivery) {
            return false;
        }

        $hasUninvoicedConfirmedItems = DeliveryItem::query()
            ->where('is_invoiced', false)
            ->whereHas('delivery', function ($q) {
                $q->where('purchase_order_id', $this->id)
                    ->where('status', DeliveryStatus::CONFIRMED->value);
            })
            ->exists();

        if ($hasUninvoicedConfirmedItems) {
            return false;
        }

        $this->update(['status' => PoStatus::COMPLETED]);

        AuditLog::log('completed', $this, [
            'po_number' => $this->po_number,
            'status' => PoStatus::COMPLETED->value,
        ], [
            'status' => PoStatus::ACTIVE->value,
        ]);

        return true;
    }

    public function isNonPo(): bool
    {
        return $this->type === PoType::NON_PO;
    }

    /**
     * PO can be edited only if no deliveries exist yet
     */
    public function canBeEdited(): bool
    {
        return $this->deliveries()->doesntExist();
    }
}
