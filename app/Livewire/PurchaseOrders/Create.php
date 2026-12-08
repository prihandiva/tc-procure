<?php

namespace App\Livewire\PurchaseOrders;

use App\Enums\DocumentType;
use App\Enums\PoStatus;
use App\Enums\PoType;
use App\Livewire\Concerns\ManagesPurchaseOrderItems;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Item;
use App\Models\PoItem;
use App\Models\PurchaseOrder;
use App\Models\Vendor;
use App\Services\TransactionEmailService;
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
class Create extends Component
{
    use ManagesPurchaseOrderItems, WithFileUploads;

    public string $po_number = '';

    public string $type = 'po';

    public ?int $vendor_id = null;

    public string $po_date = '';

    public string $notes = '';

    public mixed $document_file = null;

    public function mount(): void
    {
        Gate::authorize('create', PurchaseOrder::class);

        $this->po_date = now()->format('Y-m-d');
        $this->addItem();
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'po_number' => 'required|string|max:100|unique:purchase_orders,po_number',
            'type' => 'required|in:po,non_po',
            'vendor_id' => ['required', Rule::exists('vendors', 'id')->whereNull('deleted_at')],
            'po_date' => 'required|date',
            'notes' => 'nullable|string|max:1000',
            'document_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120', // max 5MB
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'nullable|integer|exists:items,id',
            'items.*.item_name' => 'required|string|max:255',
            'items.*.unit' => 'required|string|max:50',
            'items.*.qty_ordered' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|integer|min:0',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'po_number.required' => 'Nomor PO wajib diisi.',
            'po_number.unique' => 'Nomor PO ini sudah terdaftar sebelumnya.',
            'vendor_id.required' => 'Silakan pilih vendor catering.',
            'po_date.required' => 'Tanggal PO wajib diisi.',
            'document_file.mimes' => 'Format file dokumen harus PDF, JPG, JPEG, atau PNG.',
            'document_file.max' => 'Ukuran file dokumen maksimal 5 MB.',
            'items.min' => 'PO minimal harus memiliki 1 item barang/jasa.',
            'items.*.item_name.required' => 'Nama item wajib diisi.',
            'items.*.unit.required' => 'Satuan item wajib diisi.',
            'items.*.qty_ordered.required' => 'Kuantitas wajib diisi.',
            'items.*.qty_ordered.min' => 'Kuantitas order minimal 0.01.',
            'items.*.unit_price.required' => 'Harga satuan wajib diisi.',
            'items.*.unit_price.integer' => 'Harga satuan harus berupa angka bulat.',
            'items.*.unit_price.min' => 'Harga satuan tidak boleh negatif.',
        ];
    }

    public function save(): RedirectResponse|Redirector
    {
        Gate::authorize('create', PurchaseOrder::class);
        $this->po_number = trim($this->po_number);
        $this->validate();

        $storedPaths = [];

        try {
            $po = DB::transaction(function () use (&$storedPaths) {
                // 1. Create Purchase Order
                $po = PurchaseOrder::create([
                    'po_number' => $this->po_number,
                    'type' => PoType::from($this->type),
                    'vendor_id' => $this->vendor_id,
                    'po_date' => $this->po_date,
                    'status' => PoStatus::ACTIVE,
                    'notes' => $this->notes ?: null,
                ]);

                // 2. Create PO Items
                foreach ($this->items as $itemData) {
                    PoItem::create([
                        'purchase_order_id' => $po->id,
                        'item_id' => ! empty($itemData['item_id']) ? (int) $itemData['item_id'] : null,
                        'item_name' => trim($itemData['item_name']),
                        'unit' => trim($itemData['unit']),
                        'qty_ordered' => (float) $itemData['qty_ordered'],
                        'unit_price' => (int) $itemData['unit_price'],
                    ]);
                }

                // 3. Handle document upload if provided
                if ($this->document_file instanceof UploadedFile) {
                    Document::storeUploaded($po, $this->document_file, DocumentType::PO, 'documents/po', Auth::user()?->id, $storedPaths);
                }

                // 4. Audit Log
                AuditLog::log('created', $po, [
                    'po_number' => $po->po_number,
                    'vendor_id' => $po->vendor_id,
                    'type' => $po->type->value,
                    'items_count' => count($this->items),
                    'total_amount' => $po->total_amount,
                ]);

                return $po;
            });
        } catch (\Throwable $e) {
            Document::cleanupStoredFiles($storedPaths);
            throw $e;
        }

        app(TransactionEmailService::class)->notifyPurchaseOrderCreated($po, Auth::user());

        session()->flash('success', "Purchase Order {$po->po_number} berhasil diterbitkan.");

        return redirect()->route('purchase-orders.show', $po);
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

        return view('livewire.purchase-orders.create', [
            'vendors' => $vendors,
            'masterItems' => $masterItems,
            'catalogMap' => $catalogMap,
        ]);
    }
}
