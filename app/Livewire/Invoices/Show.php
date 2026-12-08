<?php

namespace App\Livewire\Invoices;

use App\Enums\DocumentType;
use App\Enums\InvoiceStatus;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Services\TransactionEmailService;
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

    public Invoice $invoice;

    public bool $showRejectModal = false;

    public string $reject_reason = '';

    // SPV Payment inputs
    public bool $showPayModal = false;

    public int|string $pay_amount = 0;

    public string $payment_date = '';

    public string $payment_reference = '';

    public string $payment_notes = '';

    public mixed $payment_proof = null;

    public function mount(Invoice $invoice): void
    {
        Gate::authorize('view', $invoice);

        $this->loadInvoiceRelations($invoice);
        $this->pay_amount = $this->invoice->remaining_amount;
        $this->payment_date = now()->format('Y-m-d');
    }

    protected function loadInvoiceRelations(Invoice $invoice): void
    {
        $this->invoice = $invoice->load([
            'vendor',
            'purchaseOrder.poItems',
            'invoiceLines.deliveryItem.delivery',
            'invoiceLines.deliveryItem.poItem',
            'documents.uploader',
            'payments.payer',
            'payments.document',
        ]);
    }

    public function approveInvoice(): void
    {
        Gate::authorize('approve', $this->invoice);

        $approved = DB::transaction(function () {
            $lockedInvoice = Invoice::where('id', $this->invoice->id)->lockForUpdate()->firstOrFail();

            if (! $lockedInvoice->isSubmitted()) {
                throw ValidationException::withMessages([
                    'status' => 'Status invoice tidak valid untuk disetujui.',
                ]);
            }

            if (! $lockedInvoice->allDeliveriesConfirmed()) {
                throw ValidationException::withMessages([
                    'status' => 'Seluruh Surat Jalan (DO) pada invoice ini harus diverifikasi fisik oleh Tim TC terlebih dahulu sebelum invoice dapat disetujui.',
                ]);
            }

            $lockedInvoice->update([
                'status' => InvoiceStatus::APPROVED,
            ]);

            AuditLog::log('approved', $lockedInvoice, [
                'invoice_number' => $lockedInvoice->invoice_number,
                'total_amount' => $lockedInvoice->total_amount,
                'three_way_matched' => $lockedInvoice->isThreeWayMatched(),
            ]);

            return $lockedInvoice;
        });

        $this->loadInvoiceRelations($approved->fresh() ?? $this->invoice);
        app(TransactionEmailService::class)->notifyInvoiceApproved($this->invoice, Auth::user());

        session()->flash('success', "Tagihan {$this->invoice->invoice_number} berhasil disetujui (3-Way Match terverifikasi) dan siap dibayarkan.");
        $this->dispatch('refresh-notifications');
    }

    public function rejectInvoice(): void
    {
        Gate::authorize('reject', $this->invoice);

        $this->validate([
            'reject_reason' => 'required|string|min:5|max:1000',
        ], [
            'reject_reason.required' => 'Alasan penolakan invoice wajib diisi.',
            'reject_reason.min' => 'Alasan penolakan minimal 5 karakter.',
        ]);

        $rejected = DB::transaction(function () {
            $lockedInvoice = Invoice::where('id', $this->invoice->id)->lockForUpdate()->firstOrFail();

            if (! $lockedInvoice->isSubmitted()) {
                throw ValidationException::withMessages([
                    'status' => 'Status invoice tidak valid untuk ditolak.',
                ]);
            }

            // Unlock delivery items so they can be re-billed
            foreach ($lockedInvoice->invoiceLines as $line) {
                $line->deliveryItem()->update(['is_invoiced' => false]);
            }

            $lockedInvoice->update([
                'status' => InvoiceStatus::REJECTED,
                'reject_reason' => $this->reject_reason,
            ]);

            AuditLog::log('rejected', $lockedInvoice, [
                'invoice_number' => $lockedInvoice->invoice_number,
                'reason' => $this->reject_reason,
            ]);

            return $lockedInvoice;
        });

        $this->showRejectModal = false;
        $this->loadInvoiceRelations($rejected->fresh() ?? $this->invoice);
        app(TransactionEmailService::class)->notifyInvoiceRejected($this->invoice, Auth::user());

        session()->flash('success', "Tagihan {$this->invoice->invoice_number} ditolak. Baris pengiriman telah dilepas sehingga vendor dapat merevisi tagihan.");
        $this->dispatch('refresh-notifications');
    }

    public function openPayModal(): void
    {
        Gate::authorize('pay', $this->invoice);

        $this->resetValidation(['pay_amount', 'payment_date', 'payment_reference', 'payment_notes', 'payment_proof']);
        $this->pay_amount = $this->invoice->remaining_amount;
        $this->payment_date = now()->format('Y-m-d');
        $this->payment_reference = '';
        $this->payment_notes = '';
        $this->payment_proof = null;
        $this->showPayModal = true;
    }

    public function payFullAmount(): void
    {
        Gate::authorize('pay', $this->invoice);
        $this->pay_amount = $this->invoice->remaining_amount;
    }

    public function recordPayment(): void
    {
        Gate::authorize('pay', $this->invoice);

        $maxAmount = max(1, $this->invoice->remaining_amount);

        $this->validate([
            'pay_amount' => ['required', 'integer', 'min:1', "max:{$maxAmount}"],
            'payment_date' => ['required', 'date'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'payment_notes' => ['nullable', 'string', 'max:1000'],
            'payment_proof' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], [
            'pay_amount.required' => 'Nominal pembayaran wajib diisi.',
            'pay_amount.integer' => 'Nominal pembayaran harus berupa angka bulat rupiah.',
            'pay_amount.min' => 'Nominal pembayaran minimal Rp 1.',
            'pay_amount.max' => 'Nominal pembayaran tidak boleh melebihi sisa tagihan (Rp '.number_format($this->invoice->remaining_amount, 0, ',', '.').').',
            'payment_date.required' => 'Tanggal pembayaran wajib diisi.',
            'payment_proof.mimes' => 'Format bukti bayar harus PDF, JPG, JPEG, atau PNG.',
            'payment_proof.max' => 'Ukuran file bukti bayar maksimal 5 MB.',
        ]);

        $amount = (int) $this->pay_amount;
        $storedPaths = [];

        try {
            [$paidInvoice, $payment] = DB::transaction(function () use ($amount, &$storedPaths) {
                $lockedInvoice = Invoice::where('id', $this->invoice->id)->lockForUpdate()->firstOrFail();

                if (! $lockedInvoice->canBePaid()) {
                    throw ValidationException::withMessages([
                        'pay_amount' => 'Invoice ini sudah lunas atau statusnya tidak valid untuk dibayar.',
                    ]);
                }

                if (! $lockedInvoice->allDeliveriesConfirmed()) {
                    throw ValidationException::withMessages([
                        'pay_amount' => 'Pembayaran belum dapat dicatat karena masih ada Surat Jalan (DO) pada invoice ini yang belum diverifikasi fisik oleh Tim TC.',
                    ]);
                }

                if ($amount > $lockedInvoice->remaining_amount) {
                    throw ValidationException::withMessages([
                        'pay_amount' => 'Nominal pembayaran melebihi sisa tagihan saat ini.',
                    ]);
                }

                $document = null;
                if ($this->payment_proof instanceof UploadedFile) {
                    $document = Document::storeUploaded($lockedInvoice, $this->payment_proof, DocumentType::PAYMENT_PROOF, 'documents/invoices', Auth::user()?->id, $storedPaths);
                }

                $payment = InvoicePayment::create([
                    'invoice_id' => $lockedInvoice->id,
                    'amount' => $amount,
                    'payment_date' => $this->payment_date,
                    'reference_number' => trim($this->payment_reference) !== '' ? trim($this->payment_reference) : null,
                    'notes' => $this->payment_notes ? trim($this->payment_notes) : null,
                    'paid_by' => Auth::id(),
                    'document_id' => $document?->id,
                ]);

                $newPaidAmount = $lockedInvoice->effective_paid_amount + $amount;
                $newStatus = $newPaidAmount >= $lockedInvoice->total_amount
                    ? InvoiceStatus::PAID
                    : InvoiceStatus::IN_PAYMENT;

                $oldStatus = $lockedInvoice->status->value;
                $oldPaidAmount = $lockedInvoice->effective_paid_amount;

                $lockedInvoice->update([
                    'paid_amount' => $newPaidAmount,
                    'paid_at' => now(),
                    'status' => $newStatus,
                ]);

                if ($newStatus === InvoiceStatus::PAID) {
                    $lockedInvoice->purchaseOrder?->markCompletedIfEligible();
                }

                AuditLog::log(
                    action: $newStatus === InvoiceStatus::PAID ? 'invoice.paid' : 'invoice.partial_paid',
                    auditable: $lockedInvoice,
                    newValues: [
                        'amount' => $amount,
                        'paid_amount' => $newPaidAmount,
                        'status' => $newStatus->value,
                        'payment_date' => $this->payment_date,
                        'reference_number' => $payment->reference_number,
                    ],
                    oldValues: [
                        'paid_amount' => $oldPaidAmount,
                        'status' => $oldStatus,
                    ],
                );

                return [$lockedInvoice, $payment];
            });
        } catch (\Throwable $e) {
            Document::cleanupStoredFiles($storedPaths);
            throw $e;
        }

        $this->showPayModal = false;
        $this->payment_reference = '';
        $this->payment_notes = '';
        $this->payment_proof = null;
        $this->loadInvoiceRelations($paidInvoice->fresh() ?? $this->invoice);
        $this->pay_amount = $this->invoice->remaining_amount;

        app(TransactionEmailService::class)->notifyInvoicePaid($this->invoice, $payment, Auth::user());

        $formattedAmount = number_format($amount, 0, ',', '.');
        $statusMsg = $this->invoice->isPaid()
            ? "Pembayaran sebesar Rp {$formattedAmount} berhasil dicatat. Invoice {$this->invoice->invoice_number} kini berstatus LUNAS."
            : "Pembayaran sebagian sebesar Rp {$formattedAmount} berhasil dicatat. Sisa tagihan: Rp ".number_format($this->invoice->remaining_amount, 0, ',', '.').'.';

        session()->flash('success', $statusMsg);
        $this->dispatch('refresh-notifications');
    }

    public function render(): View
    {
        Gate::authorize('view', $this->invoice);

        $user = Auth::user();
        $isSpv = $user->isSuperAdmin() || $user->isSpv();
        $unconfirmedDeliveries = $this->invoice->unconfirmedDeliveries();
        $allDeliveriesConfirmed = $unconfirmedDeliveries->isEmpty();

        return view('livewire.invoices.show', [
            'canVerify' => $isSpv && $this->invoice->isSubmitted(),
            'canApprove' => $isSpv && $this->invoice->isSubmitted() && $allDeliveriesConfirmed,
            'canPay' => $isSpv && $this->invoice->canBePaid() && $allDeliveriesConfirmed,
            'unconfirmedDeliveries' => $unconfirmedDeliveries,
            'allDeliveriesConfirmed' => $allDeliveriesConfirmed,
        ]);
    }
}
