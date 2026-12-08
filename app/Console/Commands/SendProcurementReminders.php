<?php

namespace App\Console\Commands;

use App\Enums\DeliveryStatus;
use App\Enums\InvoiceStatus;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Services\TransactionEmailService;
use Illuminate\Console\Command;

class SendProcurementReminders extends Command
{
    protected $signature = 'tcprocure:send-reminders {--dry-run : Tampilkan ringkasan tanpa mengirim email}';

    protected $description = 'Kirim pengingat harian kepada SPV untuk invoice melewati jatuh tempo (TOP 14 hari) dan DO tertunda.';

    public function handle(TransactionEmailService $emailService): int
    {
        $overdueCutoff = now()->subDays(Invoice::PAYMENT_TERMS_DAYS)->toDateString();

        $overdueInvoices = Invoice::withoutGlobalScopes()
            ->with('vendor')
            ->whereIn('status', [
                InvoiceStatus::SUBMITTED->value,
                InvoiceStatus::APPROVED->value,
                InvoiceStatus::IN_PAYMENT->value,
            ])
            ->whereDate('invoice_date', '<', $overdueCutoff)
            ->get()
            ->filter(fn (Invoice $invoice) => $invoice->isOverdue())
            ->values();

        $pendingDeliveries = Delivery::withoutGlobalScopes()
            ->with('vendor')
            ->where('status', DeliveryStatus::SUBMITTED->value)
            ->whereDate('delivery_date', '<=', now()->subDay()->toDateString())
            ->get();

        if ($overdueInvoices->isEmpty() && $pendingDeliveries->isEmpty()) {
            $this->info('Tidak ada invoice jatuh tempo maupun DO tertunda saat ini.');

            return self::SUCCESS;
        }

        $this->info("Ditemukan {$overdueInvoices->count()} invoice overdue dan {$pendingDeliveries->count()} DO tertunda.");

        if ($this->option('dry-run')) {
            $this->comment('Mode dry-run aktif: email tidak dikirim.');

            return self::SUCCESS;
        }

        $emailService->notifySpvDailyReminder($overdueInvoices, $pendingDeliveries);
        $this->info('Pengingat harian berhasil dikirim.');

        return self::SUCCESS;
    }
}
