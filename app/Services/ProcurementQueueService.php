<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PoStatus;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ProcurementQueueService
{
    /**
     * Base query for active POs that still have remaining physical delivery quota (evaluated in SQL).
     *
     * @return Builder<PurchaseOrder>
     */
    protected function activePosWithRemainingQuotaQuery(User $user): Builder
    {
        $confirmedStatus = DeliveryStatus::CONFIRMED->value;

        return PurchaseOrder::query()
            ->when($user->isVendor(), fn ($q) => $q->where('vendor_id', $user->vendor_id))
            ->where('status', PoStatus::ACTIVE->value)
            ->whereRaw(
                '(SELECT COALESCE(SUM(po_items.qty_ordered), 0)
                  FROM po_items
                  WHERE po_items.purchase_order_id = purchase_orders.id
                    AND po_items.deleted_at IS NULL)
                >
                (SELECT COALESCE(SUM(delivery_items.qty_received), 0)
                  FROM delivery_items
                  INNER JOIN po_items ON po_items.id = delivery_items.po_item_id
                  INNER JOIN deliveries ON deliveries.id = delivery_items.delivery_id
                  WHERE po_items.purchase_order_id = purchase_orders.id
                    AND po_items.deleted_at IS NULL
                    AND delivery_items.deleted_at IS NULL
                    AND deliveries.deleted_at IS NULL
                    AND deliveries.status = ?)',
                [$confirmedStatus]
            );
    }

    /**
     * Active POs that still have remaining physical delivery quota.
     *
     * @return Collection<int, PurchaseOrder>
     */
    public function readyForDeliveryPos(User $user, ?int $limit = null): Collection
    {
        $query = $this->activePosWithRemainingQuotaQuery($user)
            ->with(['vendor', 'poItems.deliveryItems.delivery'])
            ->latest('po_date')
            ->latest('id');

        return $limit ? $query->take($limit)->get() : $query->get();
    }

    /**
     * Deliveries submitted by vendor waiting for Tim TC physical confirmation.
     *
     * @return Collection<int, Delivery>
     */
    public function pendingVerificationDeliveries(User $user, ?int $limit = null): Collection
    {
        $query = Delivery::query()
            ->when($user->isVendor(), fn ($q) => $q->where('vendor_id', $user->vendor_id))
            ->where('status', DeliveryStatus::SUBMITTED->value)
            ->with(['vendor', 'purchaseOrder', 'deliveryItems'])
            ->latest('delivery_date')
            ->latest('id');

        return $limit ? $query->take($limit)->get() : $query->get();
    }

    /**
     * POs that have deliveries (submitted or confirmed) with uninvoiced delivery items.
     * Returns mapped summary arrays ready for cards and notification bell.
     *
     * @return Collection<int, array{po: PurchaseOrder, deliveries_count: int, delivery_codes: array<int, string>, items_count: int, estimated_amount: int}>
     */
    public function readyForInvoicingPos(User $user, ?int $limit = null): Collection
    {
        $billableStatuses = [
            DeliveryStatus::SUBMITTED->value,
            DeliveryStatus::CONFIRMED->value,
        ];

        $pos = PurchaseOrder::query()
            ->when($user->isVendor(), fn ($q) => $q->where('vendor_id', $user->vendor_id))
            ->whereHas('deliveries', function ($d) use ($billableStatuses) {
                $d->whereIn('status', $billableStatuses)
                    ->whereHas('deliveryItems', fn ($di) => $di->where('is_invoiced', false));
            })
            ->with([
                'vendor',
                'deliveries' => function ($d) use ($billableStatuses) {
                    $d->whereIn('status', $billableStatuses)
                        ->whereHas('deliveryItems', fn ($di) => $di->where('is_invoiced', false))
                        ->with(['deliveryItems' => fn ($di) => $di->where('is_invoiced', false)->with('poItem')]);
                },
            ])
            ->latest('po_date')
            ->latest('id')
            ->when($limit, fn ($q) => $q->take($limit))
            ->get()
            ->map(function (PurchaseOrder $po): array {
                $unbilledItems = $po->deliveries->flatMap->deliveryItems;
                $estimatedAmount = (int) $unbilledItems->sum(function (DeliveryItem $item): int {
                    $qty = (float) ($item->qty_received ?? $item->qty_sent);
                    $price = (int) ($item->poItem->unit_price ?? 0);

                    return (int) round($qty * $price);
                });

                $deliveryCodes = $po->deliveries
                    ->map(fn (Delivery $delivery): string => $delivery->code)
                    ->values()
                    ->all();

                return [
                    'po' => $po,
                    'deliveries_count' => $po->deliveries->count(),
                    'delivery_codes' => $deliveryCodes,
                    'items_count' => $unbilledItems->count(),
                    'estimated_amount' => $estimatedAmount,
                ];
            })
            ->values();

        return $pos;
    }

    /**
     * Invoices waiting for Tim TC 3-way match verification (or rejected needing vendor revision).
     *
     * @return Collection<int, Invoice>
     */
    public function pendingVerificationInvoices(User $user, ?int $limit = null): Collection
    {
        $statuses = $user->isVendor()
            ? [InvoiceStatus::SUBMITTED->value, InvoiceStatus::REJECTED->value]
            : [InvoiceStatus::SUBMITTED->value];

        $query = Invoice::query()
            ->when($user->isVendor(), fn ($q) => $q->where('vendor_id', $user->vendor_id))
            ->whereIn('status', $statuses)
            ->with(['vendor', 'purchaseOrder'])
            ->latest('invoice_date')
            ->latest('id');

        return $limit ? $query->take($limit)->get() : $query->get();
    }

    /**
     * Invoices waiting for SPV payment (approved or partially paid).
     *
     * @return Collection<int, Invoice>
     */
    public function readyForPaymentInvoices(User $user, ?int $limit = null): Collection
    {
        if ($user->isVendor()) {
            return collect();
        }

        $query = Invoice::query()
            ->whereIn('status', [InvoiceStatus::APPROVED->value, InvoiceStatus::IN_PAYMENT->value])
            ->with(['vendor', 'purchaseOrder'])
            ->latest('invoice_date')
            ->latest('id');

        return $limit ? $query->take($limit)->get() : $query->get();
    }

    /**
     * Lightweight SQL counts for the global header notification bell.
     *
     * @return array{incoming_pos: int, pending_dos: int, ready_invoices: int, pending_invoices: int, ready_for_payment: int, total: int}
     */
    public function headerCounts(User $user): array
    {
        $isVendor = $user->isVendor();

        $pendingDosCount = Delivery::query()
            ->when($isVendor, fn ($q) => $q->where('vendor_id', $user->vendor_id))
            ->where('status', DeliveryStatus::SUBMITTED->value)
            ->count();

        $invoiceStatuses = $isVendor
            ? [InvoiceStatus::SUBMITTED->value, InvoiceStatus::REJECTED->value]
            : [InvoiceStatus::SUBMITTED->value];

        $pendingInvoicesCount = Invoice::query()
            ->when($isVendor, fn ($q) => $q->where('vendor_id', $user->vendor_id))
            ->whereIn('status', $invoiceStatuses)
            ->count();

        $readyForPaymentCount = $isVendor
            ? 0
            : Invoice::query()
                ->whereIn('status', [InvoiceStatus::APPROVED->value, InvoiceStatus::IN_PAYMENT->value])
                ->count();

        $billableStatuses = [
            DeliveryStatus::SUBMITTED->value,
            DeliveryStatus::CONFIRMED->value,
        ];

        $readyInvoicesCount = $isVendor
            ? PurchaseOrder::query()
                ->where('vendor_id', $user->vendor_id)
                ->whereHas('deliveries', function ($d) use ($billableStatuses) {
                    $d->whereIn('status', $billableStatuses)
                        ->whereHas('deliveryItems', fn ($di) => $di->where('is_invoiced', false));
                })
                ->count()
            : 0;

        $incomingPosCount = $this->activePosWithRemainingQuotaQuery($user)->count();

        $total = $isVendor
            ? ($incomingPosCount + $pendingDosCount + $readyInvoicesCount + $pendingInvoicesCount)
            : ($incomingPosCount + $pendingDosCount + $pendingInvoicesCount + $readyForPaymentCount);

        return [
            'incoming_pos' => $incomingPosCount,
            'pending_dos' => $pendingDosCount,
            'ready_invoices' => $readyInvoicesCount,
            'pending_invoices' => $pendingInvoicesCount,
            'ready_for_payment' => $readyForPaymentCount,
            'total' => $total,
        ];
    }
}
