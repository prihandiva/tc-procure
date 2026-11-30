<?php

namespace App\Models;

use App\Enums\ItemType;
use App\Traits\HasAuditTrail;
use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $name
 * @property string $unit
 * @property ItemType $type
 * @property int|null $default_price
 * @property bool $is_active
 */
class Item extends Model
{
    /** @use HasFactory<ItemFactory> */
    use HasAuditTrail, HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'unit',
        'type',
        'default_price',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => ItemType::class,
            'default_price' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isService(): bool
    {
        return $this->type === ItemType::SERVICE;
    }

    public function isGoods(): bool
    {
        return $this->type === ItemType::GOODS;
    }

    /**
     * @return HasMany<PoItem, $this>
     */
    public function poItems(): HasMany
    {
        return $this->hasMany(PoItem::class);
    }
}
