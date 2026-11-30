<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Enums\InvoiceStatus;
use App\Traits\BelongsToVendor;
use App\Traits\HasAuditTrail;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property string $invoice_number
 * @property int $vendor_id
 * @property int $purchase_order_id
 * @property CarbonInterface|null $invoice_date
 * @property int $total_amount
 * @property int $paid_amount
 * @property CarbonInterface|null $paid_at
 * @property InvoiceStatus $status
 * @property string|null $reject_reason
 * @property-read Vendor|null $vendor
 * @property-read PurchaseOrder|null $purchaseOrder
 * @property-read int $effective_paid_amount
 * @property-read int $remaining_amount
 */
class Invoice extends Model
{
    use BelongsToVendor, HasAuditTrail, HasFactory, SoftDeletes;

    protected $fillable = [
        'invoice_number',
        'vendor_id',
        'purchase_order_id',
        'invoice_date',
        'total_amount',
        'paid_amount',
        'paid_at',
        'status',
        'reject_reason',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'status' => InvoiceStatus::class,
            'total_amount' => 'integer',
            'paid_amount' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function invoiceLines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    public function lines(): HasMany
    {
        return $this->invoiceLines();
    }

    public function paymentRequests(): BelongsToMany
    {
        return $this->belongsToMany(PaymentRequest::class, 'payment_request_invoices')
            ->withTimestamps();
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class)->orderByDesc('payment_date')->orderByDesc('id');
    }

    public function getEffectivePaidAmountAttribute(): int
    {
        if ((int) $this->paid_amount > 0) {
            return (int) $this->paid_amount;
        }

        return $this->isPaid() ? (int) $this->total_amount : 0;
    }

    public function getRemainingAmountAttribute(): int
    {
        if ($this->isVoid() || $this->isRejected()) {
            return 0;
        }

        return max(0, (int) $this->total_amount - $this->effective_paid_amount);
    }

    public function canBePaid(): bool
    {
        return in_array($this->status, [
            InvoiceStatus::SUBMITTED,
            InvoiceStatus::APPROVED,
            InvoiceStatus::IN_PAYMENT,
        ], true) && $this->remaining_amount > 0;
    }

    public function getCalculatedTotalAttribute(): int
    {
        return (int) $this->invoiceLines->sum('amount');
    }

    public function isSubmitted(): bool
    {
        return $this->status === InvoiceStatus::SUBMITTED;
    }

    public function isApproved(): bool
    {
        return $this->status === InvoiceStatus::APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->status === InvoiceStatus::REJECTED;
    }

    public function isInPayment(): bool
    {
        return $this->status === InvoiceStatus::IN_PAYMENT;
    }

    public function isPaid(): bool
    {
        return $this->status === InvoiceStatus::PAID;
    }

    public function isVoid(): bool
    {
        return $this->status === InvoiceStatus::VOID;
    }

    /**
     * Term of Payment (TOP) standard: 14 hari kalender
     */
    public const PAYMENT_TERMS_DAYS = 14;

    /**
     * Toleransi selisih pembulatan wajar (maksimal Rp 1.000)
     */
    public const ROUNDING_TOLERANCE_RUPIAH = 1000;

    /**
     * Tanggal jatuh tempo invoice (invoice_date + TOP)
     */
    public function getDueDateAttribute(): ?CarbonInterface
    {
        return $this->invoice_date ? $this->invoice_date->copy()->addDays(self::PAYMENT_TERMS_DAYS) : null;
    }

    /**
     * Cek apakah invoice telah melewati jatuh tempo pembayaran (Overdue)
     */
    public function isOverdue(): bool
    {
        if ($this->isPaid() || $this->isVoid() || $this->isRejected() || ! $this->due_date) {
            return false;
        }

        return $this->due_date->endOfDay()->isPast();
    }

    /**
     * Jumlah hari keterlambatan pembayaran
     */
    public function getDaysOverdueAttribute(): int
    {
        if (! $this->isOverdue() || ! $this->due_date) {
            return 0;
        }

        return (int) abs(now()->startOfDay()->diffInDays($this->due_date->startOfDay()));
    }

    /**
     * Check if any delivery item in this invoice is already billed on another active invoice (anti double-billing)
     */
    public function hasDuplicateDeliveryItems(): bool
    {
        $deliveryItemIds = $this->invoiceLines()
            ->pluck('delivery_item_id')
            ->filter()
            ->values();

        if ($deliveryItemIds->isEmpty()) {
            return false;
        }

        return InvoiceLine::query()
            ->whereIn('delivery_item_id', $deliveryItemIds)
            ->where('invoice_id', '!=', $this->id)
            ->whereHas('invoice', function ($q) {
                $q->withoutGlobalScopes()
                    ->whereNotIn('status', [InvoiceStatus::VOID->value, InvoiceStatus::REJECTED->value]);
            })
            ->exists();
    }

    /**
     * Linked deliveries that have not yet been confirmed by Tim TC (submitted or rejected).
     *
     * @return Collection<int, Delivery>
     */
    public function unconfirmedDeliveries(): Collection
    {
        $this->loadMissing('invoiceLines.deliveryItem.delivery');

        /** @var array<int, Delivery> $deliveries */
        $deliveries = [];

        foreach ($this->invoiceLines as $line) {
            /** @var InvoiceLine $line */
            $deliveryItem = $line->deliveryItem;
            $delivery = $deliveryItem?->delivery;

            if ($delivery instanceof Delivery && $delivery->status !== DeliveryStatus::CONFIRMED) {
                $deliveries[$delivery->id] = $delivery;
            }
        }

        return collect(array_values($deliveries));
    }

    /**
     * Whether all deliveries referenced by this invoice have been physically confirmed by Tim TC.
     */
    public function allDeliveriesConfirmed(): bool
    {
        return $this->unconfirmedDeliveries()->isEmpty();
    }

    /**
     * Check if this vendor has another invoice with the same number (informational; allowed when using PO number)
     */
    public function hasDuplicateNumber(): bool
    {
        return static::withoutGlobalScopes()
            ->where('vendor_id', $this->vendor_id)
            ->where('invoice_number', $this->invoice_number)
            ->where('id', '!=', $this->id)
            ->whereNotIn('status', [InvoiceStatus::VOID->value, InvoiceStatus::REJECTED->value])
            ->exists();
    }

    /**
     * 3-Way Match Check 1: Unit prices match PO locked prices (dengan toleransi pembulatan pecahan)
     */
    public function checkPriceMatch(): bool
    {
        foreach ($this->invoiceLines as $line) {
            $poPrice = $line->deliveryItem->poItem->unit_price ?? null;
            if ($poPrice === null || abs($line->unit_price - $poPrice) > 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * 3-Way Match Check 2: Billed quantities match confirmed physically received quantities
     * Menggunakan toleransi floating-point 0.001 untuk menghindari kendala pembulatan desimal
     */
    public function checkQuantityMatch(): bool
    {
        foreach ($this->invoiceLines as $line) {
            $delivery = $line->deliveryItem->delivery;
            if ($delivery && $delivery->isRejected()) {
                return false;
            }

            $expectedQty = $line->deliveryItem->qty_received ?? $line->deliveryItem->qty_sent;
            if ($expectedQty === null || abs((float) $line->qty - (float) $expectedQty) > 0.001) {
                return false;
            }
        }

        return true;
    }

    /**
     * Suggest default invoice number pre-filled directly from the Purchase Order number.
     * Multiple invoices for the same PO are allowed to share the PO number; uniqueness lives on `id`.
     */
    public static function suggestNumberForPo(PurchaseOrder $po): string
    {
        return trim($po->po_number);
    }

    /**
     * Full 3-Way Match Evaluation
     */
    public function isThreeWayMatched(): bool
    {
        return ! $this->hasDuplicateDeliveryItems() && $this->checkPriceMatch() && $this->checkQuantityMatch();
    }
}
