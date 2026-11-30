<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\PoStatus;
use App\Models\Invoice;
use App\Models\Vendor;
use Illuminate\Support\Collection;

class VendorBalanceService
{
    /**
     * Summarize active PO quotas, confirmed deliveries, invoiced amounts, and paid amounts per active vendor
     * in two eager-loaded queries (eliminating per-vendor N+1 invoice queries).
     *
     * @return Collection<int, array{
     *     id: int,
     *     name: string,
     *     active_po_count: int,
     *     po_value: int,
     *     delivered_value: int,
     *     remaining_value: int,
     *     invoiced_value: int,
     *     paid_value: int,
     *     unpaid_value: int
     * }>
     */
    public function summarize(?int $vendorId = null): Collection
    {
        $vendors = Vendor::active()
            ->when($vendorId, fn ($q) => $q->where('id', $vendorId))
            ->with(['purchaseOrders' => function ($query) {
                $query->where('status', PoStatus::ACTIVE->value)
                    ->with('poItems.deliveryItems.delivery');
            }])
            ->orderBy('name')
            ->get();

        if ($vendors->isEmpty()) {
            return collect();
        }

        $invoicesByVendor = Invoice::withoutGlobalScopes()
            ->whereIn('vendor_id', $vendors->pluck('id'))
            ->whereIn('status', [
                InvoiceStatus::SUBMITTED->value,
                InvoiceStatus::APPROVED->value,
                InvoiceStatus::IN_PAYMENT->value,
                InvoiceStatus::PAID->value,
            ])
            ->get()
            ->groupBy('vendor_id');

        return $vendors->map(function (Vendor $vendor) use ($invoicesByVendor): array {
            $pos = $vendor->purchaseOrders;
            $poValue = (int) $pos->sum(fn ($po) => (int) $po->total_amount);
            $deliveredValue = (int) $pos->sum(fn ($po) => (int) $po->total_amount_delivered);
            $remainingValue = max(0, $poValue - $deliveredValue);

            $invoices = $invoicesByVendor->get($vendor->id, collect());
            $invoicedValue = (int) $invoices->sum(fn (Invoice $invoice) => (int) $invoice->total_amount);
            $paidValue = (int) $invoices->sum(fn (Invoice $invoice) => $invoice->effective_paid_amount);

            return [
                'id' => $vendor->id,
                'name' => $vendor->name,
                'active_po_count' => $pos->count(),
                'po_value' => $poValue,
                'delivered_value' => $deliveredValue,
                'remaining_value' => $remainingValue,
                'invoiced_value' => $invoicedValue,
                'paid_value' => $paidValue,
                'unpaid_value' => max(0, $invoicedValue - $paidValue),
            ];
        })->values();
    }
}
