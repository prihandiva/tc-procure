<?php

namespace App\Models;

use App\Traits\HasAuditTrail;
use Carbon\CarbonInterface;
use Database\Factories\PostingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $document_number
 * @property CarbonInterface|null $posting_date
 * @property int $total_paid
 * @property string|null $notes
 */
class Posting extends Model
{
    /** @use HasFactory<PostingFactory> */
    use HasAuditTrail, HasFactory, SoftDeletes;

    protected $fillable = [
        'document_number',
        'posting_date',
        'total_paid',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'posting_date' => 'date',
            'total_paid' => 'integer',
        ];
    }

    /**
     * @return HasMany<PaymentRequest, $this>
     */
    public function paymentRequests(): HasMany
    {
        return $this->hasMany(PaymentRequest::class);
    }

    /**
     * @return MorphMany<Document, $this>
     */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }
}
