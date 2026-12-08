<?php

namespace App\Livewire\PurchaseOrders;

use App\Enums\DocumentType;
use App\Enums\PoStatus;
use App\Models\AuditLog;
use App\Models\Delivery;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class Show extends Component
{
    use WithFileUploads;

    public PurchaseOrder $purchaseOrder;

    public string $activeTab = 'items'; // items | deliveries | invoices | documents | audit

    public mixed $new_document = null;

    public string $document_type = 'po';

    public bool $showCancelModal = false;

    public string $cancel_reason = '';

    public function mount(PurchaseOrder $purchaseOrder): void
    {
        Gate::authorize('view', $purchaseOrder);
        $this->purchaseOrder = $purchaseOrder->load([
            'vendor',
            'poItems.deliveryItems.delivery',
            'deliveries.deliveryItems',
            'invoices.invoiceLines',
            'documents.uploader',
        ]);
    }

    public function uploadDocument(): void
    {
        Gate::authorize('update', $this->purchaseOrder);

        $this->validate([
            'new_document' => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'document_type' => 'required|in:po,other',
        ]);

        $storedPaths = [];

        try {
            DB::transaction(function () use (&$storedPaths): void {
                if ($this->new_document instanceof UploadedFile) {
                    Document::storeUploaded(
                        $this->purchaseOrder,
                        $this->new_document,
                        DocumentType::from($this->document_type),
                        'documents/po',
                        Auth::user()?->id,
                        $storedPaths
                    );

                    AuditLog::log('document_uploaded', $this->purchaseOrder, [
                        'file_name' => $this->new_document->getClientOriginalName(),
                    ]);
                }
            });
        } catch (\Throwable $e) {
            Document::cleanupStoredFiles($storedPaths);
            throw $e;
        }

        $this->reset(['new_document']);
        $this->purchaseOrder->load('documents.uploader');
        session()->flash('success', 'Dokumen berhasil diunggah dan disimpan di private storage.');
    }

    public function completePurchaseOrder(): void
    {
        Gate::authorize('complete', $this->purchaseOrder);

        DB::transaction(function () {
            $lockedPo = PurchaseOrder::where('id', $this->purchaseOrder->id)->lockForUpdate()->firstOrFail();

            if ($lockedPo->status !== PoStatus::ACTIVE) {
                return;
            }

            $oldStatus = $lockedPo->status->value;
            $lockedPo->update(['status' => PoStatus::COMPLETED]);

            AuditLog::log('completed', $lockedPo, [
                'po_number' => $lockedPo->po_number,
                'status' => PoStatus::COMPLETED->value,
            ], [
                'status' => $oldStatus,
            ]);
        });

        $this->purchaseOrder->refresh();
        session()->flash('success', "Purchase Order {$this->purchaseOrder->po_number} ditandai Selesai.");
    }

    public function cancelPurchaseOrder(): void
    {
        Gate::authorize('cancel', $this->purchaseOrder);

        $this->validate([
            'cancel_reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'cancel_reason.required' => 'Alasan pembatalan PO wajib diisi.',
            'cancel_reason.min' => 'Alasan pembatalan PO minimal 5 karakter.',
        ]);

        DB::transaction(function () {
            $lockedPo = PurchaseOrder::where('id', $this->purchaseOrder->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedPo->status, [PoStatus::CANCELLED, PoStatus::COMPLETED], true)) {
                throw ValidationException::withMessages([
                    'cancel_reason' => 'PO ini sudah berstatus Selesai atau Dibatalkan.',
                ]);
            }

            if ($lockedPo->deliveries()->where('status', 'confirmed')->exists()) {
                throw ValidationException::withMessages([
                    'cancel_reason' => 'PO tidak dapat dibatalkan karena sudah memiliki Surat Jalan (DO) terkonfirmasi.',
                ]);
            }

            $oldStatus = $lockedPo->status->value;
            $reason = trim($this->cancel_reason);
            $updatedNotes = $lockedPo->notes
                ? $lockedPo->notes."\n\n[Dibatalkan]: ".$reason
                : '[Dibatalkan]: '.$reason;

            $lockedPo->update([
                'status' => PoStatus::CANCELLED,
                'notes' => $updatedNotes,
            ]);

            AuditLog::log('cancelled', $lockedPo, [
                'po_number' => $lockedPo->po_number,
                'status' => PoStatus::CANCELLED->value,
                'reason' => $reason,
            ], [
                'status' => $oldStatus,
            ]);
        });

        $this->showCancelModal = false;
        $this->cancel_reason = '';
        $this->purchaseOrder->refresh();
        session()->flash('success', "Purchase Order {$this->purchaseOrder->po_number} telah dibatalkan.");
    }

    public function render(): View
    {
        Gate::authorize('view', $this->purchaseOrder);

        $user = Auth::user();
        $canViewAudit = $user->isSuperAdmin() || $user->isSpv();

        $auditLogs = $canViewAudit
            ? AuditLog::with('user')
                ->where(function ($query): void {
                    $deliveryIds = $this->purchaseOrder->deliveries->pluck('id')->all();
                    $invoiceIds = $this->purchaseOrder->invoices->pluck('id')->all();

                    $query->where(function ($sub): void {
                        $sub->where('auditable_type', PurchaseOrder::class)
                            ->where('auditable_id', $this->purchaseOrder->id);
                    });

                    if ($deliveryIds !== []) {
                        $query->orWhere(function ($sub) use ($deliveryIds): void {
                            $sub->where('auditable_type', Delivery::class)
                                ->whereIn('auditable_id', $deliveryIds);
                        });
                    }

                    if ($invoiceIds !== []) {
                        $query->orWhere(function ($sub) use ($invoiceIds): void {
                            $sub->where('auditable_type', Invoice::class)
                                ->whereIn('auditable_id', $invoiceIds);
                        });
                    }
                })
                ->latest('created_at')
                ->latest('id')
                ->take(25)
                ->get()
            : collect();

        return view('livewire.purchase-orders.show', [
            'isVendor' => $user->isVendor(),
            'canEdit' => $this->purchaseOrder->canBeEdited() && ($user->isSuperAdmin() || $user->isSpv()),
            'canComplete' => $user->can('complete', $this->purchaseOrder),
            'canCancel' => $user->can('cancel', $this->purchaseOrder),
            'canViewAudit' => $canViewAudit,
            'auditLogs' => $auditLogs,
        ]);
    }
}
