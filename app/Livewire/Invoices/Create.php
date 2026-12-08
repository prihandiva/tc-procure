<?php

namespace App\Livewire\Invoices;

use App\Enums\DeliveryStatus;
use App\Enums\DocumentType;
use App\Enums\InvoiceStatus;
use App\Enums\PoStatus;
use App\Models\AuditLog;
use App\Models\DeliveryItem;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\PurchaseOrder;
use App\Services\TransactionEmailService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportRedirects\Redirector;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class Create extends Component
{
    use WithFileUploads;

    public ?int $purchase_order_id = null;

    public string $invoice_number = '';

    #[Locked]
    public string $auto_filled_number = '';

    public string $invoice_date = '';

    public mixed $document_file = null;

    /**
     * @var array<int> IDs of delivery_items selected for this invoice
     */
    public array $selected_item_ids = [];

    public function mount(?int $po_id = null): void
    {
        Gate::authorize('create', Invoice::class);

        $this->invoice_date = now()->format('Y-m-d');

        $requestedPoId = $po_id ?? (request()->filled('po_id') ? request()->integer('po_id') : null);

        if ($requestedPoId) {
            $this->purchase_order_id = $requestedPoId;
            $this->loadEligibleDeliveryItems();
        }
    }

    public function updatedPurchaseOrderId(): void
    {
        $this->loadEligibleDeliveryItems();
    }

    public function loadEligibleDeliveryItems(): void
    {
        $this->selected_item_ids = [];

        if (! $this->purchase_order_id) {
            if (trim($this->invoice_number) === $this->auto_filled_number) {
                $this->invoice_number = '';
            }
            $this->auto_filled_number = '';

            return;
        }

        $po = PurchaseOrder::find($this->purchase_order_id);
        if (! $po) {
            if (trim($this->invoice_number) === $this->auto_filled_number) {
                $this->invoice_number = '';
            }
            $this->auto_filled_number = '';

            return;
        }

        Gate::authorize('view', $po);

        $suggested = Invoice::suggestNumberForPo($po);
        if (trim($this->invoice_number) === '' || trim($this->invoice_number) === $this->auto_filled_number) {
            $this->invoice_number = $suggested;
        }
        $this->auto_filled_number = $suggested;

        $items = DeliveryItem::query()
            ->where('is_invoiced', false)
            ->whereHas('delivery', function ($q) {
                $q->where('purchase_order_id', $this->purchase_order_id)
                    ->whereIn('status', [
                        DeliveryStatus::SUBMITTED->value,
                        DeliveryStatus::CONFIRMED->value,
                    ]);
            })
            ->pluck('id')
            ->toArray();

        $this->selected_item_ids = $items;
    }

    public function getTotalAmountProperty(): int
    {
        if (empty($this->selected_item_ids)) {
            return 0;
        }

        $items = DeliveryItem::with('poItem')
            ->whereIn('id', $this->selected_item_ids)
            ->get();

        return (int) $items->sum(function ($item) {
            $qty = (float) ($item->qty_received ?? $item->qty_sent);
            $price = $item->poItem->unit_price ?? 0;

            return (int) round($qty * $price);
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'purchase_order_id' => 'required|exists:purchase_orders,id',
            'invoice_number' => [
                'required',
                'string',
                'max:100',
            ],
            'invoice_date' => 'required|date',
            'document_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'selected_item_ids' => 'required|array|min:1',
            'selected_item_ids.*' => 'exists:delivery_items,id',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'purchase_order_id.required' => 'Silakan pilih Purchase Order acuan tagihan.',
            'invoice_number.required' => 'Nomor invoice/faktur wajib diisi.',
            'invoice_date.required' => 'Tanggal invoice wajib diisi.',
            'document_file.mimes' => 'Format berkas invoice harus PDF, JPG, JPEG, atau PNG.',
            'document_file.max' => 'Ukuran berkas invoice maksimal 5 MB.',
            'selected_item_ids.min' => 'Pilih minimal satu pengiriman (DO) untuk ditagihkan.',
        ];
    }

    public function save(): RedirectResponse|Redirector
    {
        Gate::authorize('create', Invoice::class);
        $this->invoice_number = trim($this->invoice_number);
        $this->validate();

        $storedPaths = [];

        try {
            $invoice = DB::transaction(function () use (&$storedPaths) {
                $po = PurchaseOrder::where('id', $this->purchase_order_id)->lockForUpdate()->firstOrFail();
                Gate::authorize('view', $po);

                if ($po->status === PoStatus::CANCELLED) {
                    throw ValidationException::withMessages([
                        'purchase_order_id' => "PO {$po->po_number} berstatus Dibatalkan sehingga tidak dapat dibuatkan tagihan.",
                    ]);
                }

                $selectedIds = array_values(array_unique(array_map('intval', $this->selected_item_ids)));

                // Lock selected delivery items and verify none is already invoiced (Anti Double-Billing)
                $deliveryItems = DeliveryItem::with(['delivery', 'poItem'])
                    ->whereIn('id', $selectedIds)
                    ->lockForUpdate()
                    ->get();

                if ($deliveryItems->isEmpty() || $deliveryItems->count() !== count($selectedIds)) {
                    throw ValidationException::withMessages([
                        'selected_item_ids' => 'Sebagian baris pengiriman yang dipilih tidak lagi tersedia. Silakan muat ulang pilihan.',
                    ]);
                }

                foreach ($deliveryItems as $dItem) {
                    if (! $dItem->delivery || ! $dItem->poItem) {
                        throw ValidationException::withMessages([
                            'selected_item_ids' => 'Data surat jalan atau item PO untuk baris pengiriman tidak ditemukan.',
                        ]);
                    }
                    if ((int) $dItem->delivery->purchase_order_id !== (int) $po->id) {
                        throw ValidationException::withMessages([
                            'selected_item_ids' => "Baris pengiriman {$dItem->poItem->item_name} tidak berasal dari PO {$po->po_number}.",
                        ]);
                    }
                    if ($dItem->is_invoiced) {
                        throw ValidationException::withMessages([
                            'selected_item_ids' => "Baris pengiriman {$dItem->poItem->item_name} pada DO {$dItem->delivery->code} sudah masuk ke dalam invoice aktif lain.",
                        ]);
                    }
                    if ($dItem->delivery->status === DeliveryStatus::REJECTED) {
                        throw ValidationException::withMessages([
                            'selected_item_ids' => "Pengiriman {$dItem->delivery->code} berstatus Ditolak sehingga tidak dapat ditagihkan.",
                        ]);
                    }
                }

                // Create Invoice
                $invoice = Invoice::create([
                    'invoice_number' => $this->invoice_number,
                    'vendor_id' => $po->vendor_id,
                    'purchase_order_id' => $po->id,
                    'invoice_date' => $this->invoice_date,
                    'total_amount' => 0, // updated after lines created
                    'paid_amount' => 0,
                    'status' => InvoiceStatus::SUBMITTED,
                ]);

                $totalAmount = 0;

                foreach ($deliveryItems as $dItem) {
                    $qty = (float) ($dItem->qty_received ?? $dItem->qty_sent);
                    $price = (int) ($dItem->poItem->unit_price ?? 0);
                    $lineAmount = (int) round($qty * $price);
                    $totalAmount += $lineAmount;

                    InvoiceLine::create([
                        'invoice_id' => $invoice->id,
                        'delivery_item_id' => $dItem->id,
                        'qty' => $qty,
                        'unit_price' => $price,
                        'amount' => $lineAmount,
                    ]);

                    // Mark delivery item as invoiced
                    $dItem->update(['is_invoiced' => true]);
                }

                $invoice->update(['total_amount' => $totalAmount]);

                if ($this->document_file instanceof UploadedFile) {
                    Document::storeUploaded($invoice, $this->document_file, DocumentType::INVOICE, 'documents/invoices', Auth::user()?->id, $storedPaths);
                }

                AuditLog::log('created', $invoice, [
                    'invoice_number' => $invoice->invoice_number,
                    'total_amount' => $invoice->total_amount,
                    'lines_count' => $deliveryItems->count(),
                ]);

                return $invoice;
            });
        } catch (\Throwable $e) {
            Document::cleanupStoredFiles($storedPaths);
            throw $e;
        }

        app(TransactionEmailService::class)->notifyInvoiceCreated($invoice, Auth::user());

        session()->flash('success', "Invoice {$invoice->invoice_number} berhasil dibuat dan dikirimkan ke SPV untuk verifikasi dan pembayaran.");

        return redirect()->route('invoices.show', $invoice);
    }

    public function render(): View
    {
        $user = Auth::user();

        // Active POs with uninvoiced non-rejected delivery items
        $availablePos = PurchaseOrder::query()
            ->when($user->isVendor(), fn ($q) => $q->where('vendor_id', $user->vendor_id))
            ->whereHas('deliveries', function ($d) {
                $d->whereIn('status', [
                    DeliveryStatus::SUBMITTED->value,
                    DeliveryStatus::CONFIRMED->value,
                ])
                    ->whereHas('deliveryItems', fn ($di) => $di->where('is_invoiced', false));
            })
            ->with('vendor')
            ->latest('po_date')
            ->get();

        $eligibleDeliveryItems = collect();
        if ($this->purchase_order_id) {
            $eligibleDeliveryItems = DeliveryItem::with(['delivery', 'poItem'])
                ->where('is_invoiced', false)
                ->whereHas('delivery', function ($q) {
                    $q->where('purchase_order_id', $this->purchase_order_id)
                        ->whereIn('status', [
                            DeliveryStatus::SUBMITTED->value,
                            DeliveryStatus::CONFIRMED->value,
                        ]);
                })
                ->get()
                ->groupBy('delivery_id');
        }

        return view('livewire.invoices.create', [
            'availablePos' => $availablePos,
            'eligibleDeliveryItems' => $eligibleDeliveryItems,
        ]);
    }
}
