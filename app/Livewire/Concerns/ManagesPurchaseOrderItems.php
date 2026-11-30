<?php

namespace App\Livewire\Concerns;

use App\Models\Item;
use Illuminate\Support\Str;

/**
 * Shared purchase order item-row management for Create and Edit Livewire components.
 */
trait ManagesPurchaseOrderItems
{
    /**
     * @var array<int, array{_key?: string, id?: int|null, item_id: int|null, item_name: string, unit: string, qty_ordered: float|int|string, unit_price: int|string, subtotal: int}>
     */
    public array $items = [];

    /**
     * Tracks rows whose fields were edited manually in the current request batch
     * so deferred catalog item_id updates never overwrite custom user edits.
     *
     * @var array<int, bool>
     */
    protected array $manuallyEditedNameRows = [];

    /** @var array<int, bool> */
    protected array $manuallyEditedUnitRows = [];

    /** @var array<int, bool> */
    protected array $manuallyEditedPriceRows = [];

    public function addItem(): void
    {
        $this->items[] = [
            '_key' => Str::random(8),
            'id' => null,
            'item_id' => null,
            'item_name' => '',
            'unit' => 'pc',
            'qty_ordered' => 1,
            'unit_price' => 0,
            'subtotal' => 0,
        ];
    }

    public function removeItem(int $index): void
    {
        if (count($this->items) > 1) {
            unset($this->items[$index]);
            $this->items = array_values($this->items);
        }
    }

    public function updatingItems(mixed $value, mixed $key): void
    {
        $parts = explode('.', (string) $key);
        if (count($parts) === 2) {
            $index = (int) $parts[0];
            $field = $parts[1];

            if ($field === 'item_name') {
                $this->manuallyEditedNameRows[$index] = true;
            } elseif ($field === 'unit') {
                $this->manuallyEditedUnitRows[$index] = true;
            } elseif ($field === 'unit_price') {
                $this->manuallyEditedPriceRows[$index] = true;
            }
        }
    }

    public function updatedItems(mixed $value, mixed $key): void
    {
        // Example key: "0.item_id", "0.qty_ordered", "0.unit_price"
        $parts = explode('.', (string) $key);
        if (count($parts) === 2) {
            $index = (int) $parts[0];
            $field = $parts[1];

            if (! isset($this->items[$index])) {
                return;
            }

            if ($field === 'item_id' && ! empty($value) && is_numeric($value)) {
                $masterItem = Item::find((int) $value);
                if ($masterItem) {
                    if (empty($this->manuallyEditedNameRows[$index])) {
                        $this->items[$index]['item_name'] = $masterItem->name;
                    }
                    if (empty($this->manuallyEditedUnitRows[$index])) {
                        $this->items[$index]['unit'] = $masterItem->unit;
                    }
                    if (empty($this->manuallyEditedPriceRows[$index])) {
                        $this->items[$index]['unit_price'] = (int) ($masterItem->default_price ?? 0);
                    }
                }
            }

            // Recalculate subtotal for this item
            $qty = is_numeric($this->items[$index]['qty_ordered']) ? (float) $this->items[$index]['qty_ordered'] : 0;
            $price = is_numeric($this->items[$index]['unit_price']) ? (int) $this->items[$index]['unit_price'] : 0;
            $this->items[$index]['subtotal'] = (int) round($qty * $price);
        }
    }

    public function getTotalAmountProperty(): int
    {
        return (int) collect($this->items)->sum(function (array $item): int {
            $qty = is_numeric($item['qty_ordered']) ? (float) $item['qty_ordered'] : 0;
            $price = is_numeric($item['unit_price']) ? (int) $item['unit_price'] : 0;

            return (int) round($qty * $price);
        });
    }
}
