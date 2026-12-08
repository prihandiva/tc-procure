<?php

namespace App\Livewire\PurchaseOrders;

use App\Enums\DocumentType;
use App\Enums\PoType;
use App\Livewire\Concerns\ManagesPurchaseOrderItems;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Item;
use App\Models\PoItem;
use App\Models\PurchaseOrder;
use App\Models\Vendor;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportRedirects\Redirector;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class Edit extends Component
{
    use ManagesPurchaseOrderItems, WithFileUploads;

    public PurchaseOrder $purchaseOrder;

    public string $po_number = '';

    public string $type = 'po';

    public ?int $vendor_id = null;

    public string $po_date = '';

    public string $notes = '';

    public mixed $document_file = null;

    public function mount(PurchaseOrder $purchaseOrder): void
    {
        Gate::authorize('update', $purchaseOrder);

        if (! $purchaseOrder->canBeEdited()) {
            abort(403, 'Purchase Order ini sudah memiliki pengiriman barang sehingga tidak dapat diubah.');
        }

        $this->purchaseOrder = $purchaseOrder;
        $this->po_number = $purchaseOrder->po_number;
        $this->type = $purchaseOrder->type->value;
        $this->vendor_id = $purchaseOrder->vendor_id;
        $this->po_date = $purchaseOrder->po_date?->format('Y-m-d') ?? now()->format('Y-m-d');
        $this->notes = $purchaseOrder->notes ?? '';

        foreach ($purchaseOrder->poItems as $item) {
            $this->items[] = [
                '_key' => 'db-'.$item->id,
                'id' => $item->id,
                'item_id' => $item->item_id,
                'item_name' => $item->item_name,
                'unit' => $item->unit,
                'qty_ordered' => (float) $item->qty_ordered,
                'unit_price' => $item->unit_price,
                'subtotal' => $item->subtotal,
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'po_number' => 'required|string|max:100|unique:purchase_orders,po_number,'.$this->purchaseOrder->id,
            'type' => 'required|in:po,non_po',
            'vendor_id' => ['required', Rule::exists('vendors', 'id')->whereNull('deleted_at')],
            'po_date' => 'required|date',
            'notes' => 'nullable|string|max:1000',
            'document_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'nullable|integer|exists:items,id',
            'items.*.item_name' => 'required|string|max:255',
            'items.*.unit' => 'required|string|max:50',
            'items.*.qty_ordered' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|integer|min:0',
        ];
    }

    public function save(): RedirectResponse|Redirector
    {
        Gate::authorize('update', $this->purchaseOrder);

        if (! $this->purchaseOrder->canBeEdited()) {
            abort(403, 'PO tidak dapat diubah setelah ada pengiriman.');
        }

        $this->po_number = trim($this->po_number);
        $this->validate();

        $storedPaths = [];

        try {
            $updatedPo = DB::transaction(function () use (&$storedPaths) {
                $lockedPo = PurchaseOrder::where('id', $this->purchaseOrder->id)->lockForUpdate()->firstOrFail();

                if (! $lockedPo->canBeEdited()) {
                    abort(403, 'PO tidak dapat diubah setelah ada pengiriman.');
                }

                $oldValues = $lockedPo->only(['po_number', 'type', 'vendor_id', 'po_date', 'notes']);

                $lockedPo->update([
                    'po_number' => $this->po_number,
                    'type' => PoType::from($this->type),
                    'vendor_id' => $this->vendor_id,
                    'po_date' => $this->po_date,
                    'notes' => $this->notes ?: null,
                ]);

                // Sync PO Items: delete missing, update existing, insert new
                $keptIds = [];
                foreach ($this->items as $itemData) {
                    $payload = [
                        'item_id' => ! empty($itemData['item_id']) ? (int) $itemData['item_id'] : null,
                        'item_name' => trim($itemData['item_name']),
                        'unit' => trim($itemData['unit']),
                        'qty_ordered' => (float) $itemData['qty_ordered'],
                        'unit_price' => (int) $itemData['unit_price'],
                    ];

                    if (! empty($itemData['id'])) {
                        $item = PoItem::where('purchase_order_id', $lockedPo->id)->find($itemData['id']);
                        if ($item) {
                            $item->update($payload);
                            $keptIds[] = $item->id;

                            continue;
                        }
                    }

                    $newItem = PoItem::create(array_merge($payload, [
                        'purchase_order_id' => $lockedPo->id,
                    ]));
                    $keptIds[] = $newItem->id;
                }

                // Delete items that were removed
                PoItem::where('purchase_order_id', $lockedPo->id)
                    ->whereNotIn('id', $keptIds)
                    ->delete();

                if ($this->document_file instanceof UploadedFile) {
                    Document::storeUploaded($lockedPo, $this->document_file, DocumentType::PO, 'documents/po', Auth::user()?->id, $storedPaths);
                }

                AuditLog::log('updated', $lockedPo, $lockedPo->only(['po_number', 'vendor_id', 'type']), $oldValues);

                return $lockedPo;
            });
        } catch (\Throwable $e) {
            Document::cleanupStoredFiles($storedPaths);
            throw $e;
        }

        $this->purchaseOrder = $updatedPo;
        session()->flash('success', "Purchase Order {$updatedPo->po_number} berhasil diperbarui.");

        return redirect()->route('purchase-orders.show', $updatedPo);
    }

    public function render(): View
    {
        $vendors = Vendor::active()->orderBy('name')->get();
        $masterItems = Item::active()->orderBy('name')->get();
        $catalogMap = $masterItems->mapWithKeys(fn (Item $item) => [
            $item->id => [
                'name' => $item->name,
                'unit' => $item->unit,
                'default_price' => (int) ($item->default_price ?? 0),
            ],
        ])->all();

        return view('livewire.purchase-orders.edit', [
            'vendors' => $vendors,
            'masterItems' => $masterItems,
            'catalogMap' => $catalogMap,
        ]);
    }
}
