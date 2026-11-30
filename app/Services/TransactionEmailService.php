<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Notifications\TransactionActivityNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class TransactionEmailService
{
    public function notifyPurchaseOrderCreated(PurchaseOrder $po, ?User $actor = null): void
    {
        $po->loadMissing('vendor', 'poItems');

        $vendorName = $po->vendor->name ?? '-';
        $recipients = $this->vendorRecipients($po->vendor_id, $actor?->id);
        $url = route('purchase-orders.show', $po);

        $this->sendSafely($recipients, new TransactionActivityNotification(
            eventType: 'po.created',
            subjectLine: "[TC-Procure] PO Baru Diterbitkan: {$po->po_number}",
            headline: "Purchase Order baru telah diterbitkan oleh {$this->actorLabel($actor, 'Tim TC / SPV')} untuk {$vendorName}.",
            lines: [
                'Silakan periksa detail plafon item PO dan lakukan pengiriman (DO) sesuai kebutuhan kelas pelatihan.',
            ],
            details: [
                'Nomor PO' => $po->po_number,
                'Jenis' => $po->type->label(),
                'Vendor' => $vendorName,
                'Tanggal PO' => $po->po_date?->format('d/m/Y') ?? '-',
                'Jumlah Item' => $po->poItems->count().' item',
                'Total Nilai PO' => $this->formatRupiah($po->total_amount),
            ],
            actionLabel: 'Lihat Detail PO',
            actionUrl: $url,
        ));
    }

    public function notifyDeliveryCreated(Delivery $delivery, ?User $actor = null): void
    {
        $delivery->loadMissing('vendor', 'purchaseOrder', 'deliveryItems');

        $vendorName = $delivery->vendor->name ?? 'Vendor';
        $poNumber = $delivery->purchaseOrder->po_number ?? '-';

        $recipients = $actor?->isVendor()
            ? $this->spvRecipients($actor->id)
            : $this->vendorRecipients($delivery->vendor_id, $actor?->id);

        if ($recipients->isEmpty() && ! $actor?->isVendor()) {
            $recipients = $this->spvRecipients($actor?->id);
        }

        $url = route('deliveries.show', $delivery);

        $this->sendSafely($recipients, new TransactionActivityNotification(
            eventType: 'delivery.created',
            subjectLine: "[TC-Procure] Pengiriman Baru (DO): {$delivery->code}",
            headline: "Surat Jalan pengiriman (DO) baru telah dibuat oleh {$this->actorLabel($actor, $vendorName)}.",
            lines: [
                'Pengiriman berstatus Menunggu Konfirmasi fisik oleh SPV/Tim TC, dan vendor sudah dapat membuat tagihan (Invoice) atas DO ini.',
            ],
            details: [
                'Kode DO' => $delivery->code,
                'No. DO Vendor' => $delivery->vendor_do_number ?: '-',
                'PO Acuan' => $poNumber,
                'Vendor' => $vendorName,
                'Tanggal Kirim' => $delivery->delivery_date?->format('d/m/Y') ?? '-',
                'Total Qty Kirim' => number_format($delivery->total_qty_sent, 2, ',', '.'),
            ],
            actionLabel: 'Lihat Detail DO',
            actionUrl: $url,
        ));
    }

    public function notifyDeliveryConfirmed(Delivery $delivery, ?User $actor = null): void
    {
        $delivery->loadMissing('vendor', 'purchaseOrder', 'deliveryItems');

        $poNumber = $delivery->purchaseOrder->po_number ?? '-';
        $recipients = $this->vendorRecipients($delivery->vendor_id, $actor?->id);
        $url = route('deliveries.show', $delivery);

        $this->sendSafely($recipients, new TransactionActivityNotification(
            eventType: 'delivery.confirmed',
            subjectLine: "[TC-Procure] Pengiriman Dikonfirmasi SPV: {$delivery->code}",
            headline: "Pengiriman (DO) {$delivery->code} telah diverifikasi dan dikonfirmasi diterima oleh {$this->actorLabel($actor, 'SPV')}.",
            lines: [
                $delivery->hasDiscrepancy()
                    ? 'Catatan: Terdapat selisih antara kuantitas kirim dan kuantitas fisik yang diterima. Silakan cek detail DO.'
                    : 'Seluruh kuantitas fisik diterima sesuai dengan surat jalan pengiriman.',
            ],
            details: [
                'Kode DO' => $delivery->code,
                'PO Acuan' => $poNumber,
                'Qty Kirim' => number_format($delivery->total_qty_sent, 2, ',', '.'),
                'Qty Diterima' => number_format($delivery->total_qty_received, 2, ',', '.'),
            ],
            actionLabel: 'Lihat Detail DO',
            actionUrl: $url,
        ));
    }

    public function notifyDeliveryRejected(Delivery $delivery, ?User $actor = null): void
    {
        $delivery->loadMissing('vendor', 'purchaseOrder');

        $poNumber = $delivery->purchaseOrder->po_number ?? '-';
        $recipients = $this->vendorRecipients($delivery->vendor_id, $actor?->id);
        $url = route('deliveries.show', $delivery);

        $this->sendSafely($recipients, new TransactionActivityNotification(
            eventType: 'delivery.rejected',
            subjectLine: "[TC-Procure] Pengiriman Ditolak SPV: {$delivery->code}",
            headline: "Pengiriman (DO) {$delivery->code} ditolak oleh {$this->actorLabel($actor, 'SPV')}.",
            lines: [
                'Alasan penolakan: '.($delivery->reject_reason ?: '-'),
            ],
            details: [
                'Kode DO' => $delivery->code,
                'PO Acuan' => $poNumber,
                'Status' => $delivery->status->label(),
            ],
            actionLabel: 'Lihat Detail DO',
            actionUrl: $url,
        ));
    }

    public function notifyInvoiceCreated(Invoice $invoice, ?User $actor = null): void
    {
        $invoice->loadMissing('vendor', 'purchaseOrder', 'invoiceLines');

        $vendorName = $invoice->vendor->name ?? '-';
        $poNumber = $invoice->purchaseOrder->po_number ?? '-';
        $recipients = $this->spvRecipients($actor?->id);
        $url = route('invoices.show', $invoice);

        $this->sendSafely($recipients, new TransactionActivityNotification(
            eventType: 'invoice.created',
            subjectLine: "[TC-Procure] Invoice Baru Diajukan: {$invoice->invoice_number}",
            headline: "Vendor {$vendorName} telah membuat dan mengajukan tagihan (Invoice) baru.",
            lines: [
                'Silakan periksa kelengkapan tagihan (3-Way Match) dan lakukan verifikasi atau pencatatan pembayaran pada halaman detail invoice.',
            ],
            details: [
                'Nomor Invoice' => $invoice->invoice_number,
                'PO Acuan' => $poNumber,
                'Vendor' => $vendorName,
                'Tanggal Invoice' => $invoice->invoice_date?->format('d/m/Y') ?? '-',
                'Total Tagihan' => $this->formatRupiah($invoice->total_amount),
                'Status' => $invoice->status->label(),
            ],
            actionLabel: 'Periksa & Bayar Invoice',
            actionUrl: $url,
        ));
    }

    public function notifyInvoiceApproved(Invoice $invoice, ?User $actor = null): void
    {
        $invoice->loadMissing('vendor', 'purchaseOrder');

        $poNumber = $invoice->purchaseOrder->po_number ?? '-';
        $recipients = $this->vendorRecipients($invoice->vendor_id, $actor?->id);
        $url = route('invoices.show', $invoice);

        $this->sendSafely($recipients, new TransactionActivityNotification(
            eventType: 'invoice.approved',
            subjectLine: "[TC-Procure] Invoice Disetujui SPV: {$invoice->invoice_number}",
            headline: "Tagihan (Invoice) {$invoice->invoice_number} telah disetujui oleh {$this->actorLabel($actor, 'SPV')}.",
            lines: [
                'Invoice siap diproses pembayarannya oleh SPV Training Center.',
            ],
            details: [
                'Nomor Invoice' => $invoice->invoice_number,
                'PO Acuan' => $poNumber,
                'Total Tagihan' => $this->formatRupiah($invoice->total_amount),
                'Status' => $invoice->status->label(),
            ],
            actionLabel: 'Lihat Detail Invoice',
            actionUrl: $url,
        ));
    }

    public function notifyInvoiceRejected(Invoice $invoice, ?User $actor = null): void
    {
        $invoice->loadMissing('vendor', 'purchaseOrder');

        $poNumber = $invoice->purchaseOrder->po_number ?? '-';
        $recipients = $this->vendorRecipients($invoice->vendor_id, $actor?->id);
        $url = route('invoices.show', $invoice);

        $this->sendSafely($recipients, new TransactionActivityNotification(
            eventType: 'invoice.rejected',
            subjectLine: "[TC-Procure] Invoice Ditolak SPV: {$invoice->invoice_number}",
            headline: "Tagihan (Invoice) {$invoice->invoice_number} ditolak oleh {$this->actorLabel($actor, 'SPV')}.",
            lines: [
                'Alasan penolakan: '.($invoice->reject_reason ?: '-'),
                'Item pengiriman terkait telah dilepas kembali agar Anda dapat mengajukan ulang invoice yang telah direvisi.',
            ],
            details: [
                'Nomor Invoice' => $invoice->invoice_number,
                'PO Acuan' => $poNumber,
                'Total Tagihan' => $this->formatRupiah($invoice->total_amount),
            ],
            actionLabel: 'Lihat Detail Invoice',
            actionUrl: $url,
        ));
    }

    public function notifyInvoicePaid(Invoice $invoice, InvoicePayment $payment, ?User $actor = null): void
    {
        $invoice->loadMissing('vendor', 'purchaseOrder');

        $poNumber = $invoice->purchaseOrder->po_number ?? '-';
        $recipients = $this->vendorRecipients($invoice->vendor_id, $actor?->id);
        $url = route('invoices.show', $invoice);

        $isPaidInFull = $invoice->isPaid();
        $statusText = $isPaidInFull ? 'Lunas' : 'Dibayar Sebagian';

        $this->sendSafely($recipients, new TransactionActivityNotification(
            eventType: 'invoice.paid',
            subjectLine: "[TC-Procure] Pembayaran Invoice ({$statusText}): {$invoice->invoice_number}",
            headline: "SPV {$this->actorLabel($actor, 'Training Center')} telah mencatat pembayaran untuk Invoice {$invoice->invoice_number}.",
            lines: [
                $isPaidInFull
                    ? 'Status tagihan Anda kini telah LUNAS penuh.'
                    : 'Pembayaran parsial telah dicatat. Sisa tagihan dapat dilihat pada rincian di bawah ini.',
            ],
            details: [
                'Nomor Invoice' => $invoice->invoice_number,
                'PO Acuan' => $poNumber,
                'Nominal Dibayar Sekarang' => $this->formatRupiah($payment->amount),
                'Total Sudah Dibayar' => $this->formatRupiah($invoice->effective_paid_amount),
                'Sisa Tagihan' => $this->formatRupiah($invoice->remaining_amount),
                'Tanggal Bayar' => $payment->payment_date?->format('d/m/Y') ?? '-',
                'No. Referensi / SAP' => $payment->reference_number ?: '-',
                'Status Invoice' => $invoice->status->label(),
                'Catatan' => $payment->notes ?: '-',
            ],
            actionLabel: 'Lihat Bukti & Detail Pembayaran',
            actionUrl: $url,
        ));
    }

    /**
     * Send daily summary reminder to SPV/Superadmin for overdue invoices and pending DOs.
     *
     * @param  Collection<int, Invoice>  $overdueInvoices
     * @param  Collection<int, Delivery>  $pendingDeliveries
     */
    public function notifySpvDailyReminder(Collection $overdueInvoices, Collection $pendingDeliveries): void
    {
        if ($overdueInvoices->isEmpty() && $pendingDeliveries->isEmpty()) {
            return;
        }

        $recipients = $this->spvRecipients();

        $lines = [];
        if ($overdueInvoices->isNotEmpty()) {
            $lines[] = "Terdapat {$overdueInvoices->count()} tagihan (Invoice) yang telah melewati jatuh tempo pembayaran (TOP 14 hari).";
        }
        if ($pendingDeliveries->isNotEmpty()) {
            $lines[] = "Terdapat {$pendingDeliveries->count()} surat jalan (DO) yang masih menunggu konfirmasi fisik lebih dari 1 hari.";
        }

        $details = [];
        if ($overdueInvoices->isNotEmpty()) {
            $details['Invoice Overdue'] = $overdueInvoices
                ->take(5)
                ->map(fn (Invoice $inv) => "{$inv->invoice_number} ({$inv->days_overdue}h)")
                ->implode(', ').($overdueInvoices->count() > 5 ? ' ...' : '');
        }
        if ($pendingDeliveries->isNotEmpty()) {
            $details['DO Tertunda'] = $pendingDeliveries
                ->take(5)
                ->map(fn (Delivery $deliv) => "{$deliv->code} (#{$deliv->id})")
                ->implode(', ').($pendingDeliveries->count() > 5 ? ' ...' : '');
        }

        $this->sendSafely($recipients, new TransactionActivityNotification(
            eventType: 'procurement.daily_reminder',
            subjectLine: '[TC-Procure] Pengingat Harian: Invoice Jatuh Tempo & DO Menunggu Verifikasi',
            headline: 'Berikut ringkasan pengadaan harian yang memerlukan perhatian Tim TC / SPV.',
            lines: $lines,
            details: $details,
            actionLabel: 'Buka Dashboard TC-Procure',
            actionUrl: route('dashboard'),
        ));
    }

    /**
     * @return Collection<int, User>
     */
    protected function vendorRecipients(int $vendorId, ?int $excludeUserId = null): Collection
    {
        return User::query()
            ->active()
            ->where('role', UserRole::VENDOR->value)
            ->where('vendor_id', $vendorId)
            ->whereNotNull('email')
            ->when($excludeUserId, fn ($q) => $q->where('id', '!=', $excludeUserId))
            ->get();
    }

    /**
     * @return Collection<int, User>
     */
    protected function spvRecipients(?int $excludeUserId = null): Collection
    {
        $spvUsers = User::query()
            ->active()
            ->where('role', UserRole::SPV->value)
            ->whereNotNull('email')
            ->when($excludeUserId, fn ($q) => $q->where('id', '!=', $excludeUserId))
            ->get();

        if ($spvUsers->isNotEmpty()) {
            return $spvUsers;
        }

        return User::query()
            ->active()
            ->where('role', UserRole::SUPERADMIN->value)
            ->whereNotNull('email')
            ->when($excludeUserId, fn ($q) => $q->where('id', '!=', $excludeUserId))
            ->get();
    }

    /**
     * @param  Collection<int, User>  $recipients
     */
    protected function sendSafely(Collection $recipients, TransactionActivityNotification $notification): void
    {
        $validRecipients = $recipients->filter(fn (User $user) => ! empty(trim((string) $user->email)))->values();

        if ($validRecipients->isEmpty()) {
            return;
        }

        try {
            Notification::send($validRecipients, $notification);
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim email notifikasi transaksi.', [
                'event_type' => $notification->eventType,
                'recipient_emails' => $validRecipients->pluck('email')->all(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function actorLabel(?User $actor, string $fallback): string
    {
        return $actor?->name ?: $fallback;
    }

    protected function formatRupiah(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }
}
