<?php

namespace App\Models;

use App\Support\DocumentNumberSuggester;
use App\Traits\HasAuditTrail;
use Carbon\CarbonInterface;
use Database\Factories\PaymentRequestFactory;
use Illuminate\Database\Eloquent\Builder;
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
 * @property string $number
 * @property int|null $current_stage_id
 * @property CarbonInterface|null $submitted_at
 * @property string|null $notes
 * @property int|null $posting_id
 * @property-read int $total_amount
 */
class PaymentRequest extends Model
{
    /** @use HasFactory<PaymentRequestFactory> */
    use HasAuditTrail, HasFactory, SoftDeletes;

    protected $fillable = [
        'number',
        'current_stage_id',
        'submitted_at',
        'notes',
        'posting_id',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PaymentStage, $this>
     */
    public function currentStage(): BelongsTo
    {
        return $this->belongsTo(PaymentStage::class, 'current_stage_id');
    }

    /**
     * @return BelongsTo<Posting, $this>
     */
    public function posting(): BelongsTo
    {
        return $this->belongsTo(Posting::class);
    }

    /**
     * @return BelongsToMany<Invoice, $this>
     */
    public function invoices(): BelongsToMany
    {
        return $this->belongsToMany(Invoice::class, 'payment_request_invoices')
            ->withTimestamps();
    }

    /**
     * @return HasMany<PaymentRequestStageLog, $this>
     */
    public function stageLogs(): HasMany
    {
        return $this->hasMany(PaymentRequestStageLog::class)->orderBy('created_at', 'desc');
    }

    /**
     * @return MorphMany<Document, $this>
     */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function getTotalAmountAttribute(): int
    {
        return (int) $this->invoices->sum('total_amount');
    }

    public function isPosted(): bool
    {
        return $this->posting_id !== null;
    }

    /**
     * @return Collection<int, Vendor|null>
     */
    public function getVendorsAttribute(): Collection
    {
        return $this->invoices->map->vendor->unique('id')->values();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePosted(Builder $query): Builder
    {
        return $query->whereNotNull('posting_id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeUnposted(Builder $query): Builder
    {
        return $query->whereNull('posting_id');
    }

    /**
     * Suggest default Payment Request number pre-filled from the Purchase Order number.
     */
    public static function suggestNumberForPo(PurchaseOrder $po): string
    {
        return DocumentNumberSuggester::fromPo(
            $po,
            fn (string $candidate) => static::withTrashed()
                ->where('number', $candidate)
                ->exists()
        );
    }
}
