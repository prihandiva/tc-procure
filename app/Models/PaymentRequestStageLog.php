<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $payment_request_id
 * @property int|null $from_stage_id
 * @property int $to_stage_id
 * @property int|null $changed_by
 * @property string|null $notes
 * @property CarbonInterface|null $created_at
 */
class PaymentRequestStageLog extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'payment_request_id',
        'from_stage_id',
        'to_stage_id',
        'changed_by',
        'notes',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PaymentRequest, $this>
     */
    public function paymentRequest(): BelongsTo
    {
        return $this->belongsTo(PaymentRequest::class);
    }

    /**
     * @return BelongsTo<PaymentStage, $this>
     */
    public function fromStage(): BelongsTo
    {
        return $this->belongsTo(PaymentStage::class, 'from_stage_id');
    }

    /**
     * @return BelongsTo<PaymentStage, $this>
     */
    public function toStage(): BelongsTo
    {
        return $this->belongsTo(PaymentStage::class, 'to_stage_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
