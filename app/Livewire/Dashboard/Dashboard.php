<?php

namespace App\Livewire\Dashboard;

use App\Enums\DeliveryStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PoStatus;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\Vendor;
use App\Services\VendorBalanceService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Dashboard extends Component
{
    public function render(): View
    {
        /** @var User $user */
        $user = Auth::user();

        if ($user->isVendor()) {
            return $this->renderVendorDashboard($user);
        }

        return $this->renderSpvDashboard();
    }

    private function renderSpvDashboard(): View
    {
        // 1. Alert Metrics
        $pendingDeliveriesCount = Delivery::where('status', DeliveryStatus::SUBMITTED)->count();
        $pendingInvoicesCount = Invoice::where('status', InvoiceStatus::SUBMITTED)->count();
        $unpaidInvoicesCount = Invoice::whereIn('status', [
            InvoiceStatus::SUBMITTED,
            InvoiceStatus::APPROVED,
            InvoiceStatus::IN_PAYMENT,
        ])->count();

        // 2. PO Metrics
        $activePos = PurchaseOrder::where('status', PoStatus::ACTIVE)
            ->with(['poItems.deliveryItems.delivery', 'vendor'])
            ->get();
        $activePoCount = $activePos->count();
        $totalPoValue = (int) $activePos->sum(fn ($po) => (int) $po->total_amount);

        // Delivered and Remaining Calculations
        $totalDeliveredValue = (int) $activePos->sum(fn ($po) => (int) $po->total_amount_delivered);
        $totalRemainingValue = max(0, $totalPoValue - $totalDeliveredValue);

        // 3. Financial Metrics (SQL aggregation)
        $totalPaidValue = (int) Invoice::whereIn('status', [
            InvoiceStatus::SUBMITTED->value,
            InvoiceStatus::APPROVED->value,
            InvoiceStatus::IN_PAYMENT->value,
            InvoiceStatus::PAID->value,
        ])
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN paid_amount > 0 THEN paid_amount WHEN status = ? THEN total_amount ELSE 0 END), 0) as paid_sum',
                [InvoiceStatus::PAID->value]
            )
            ->value('paid_sum');

        // 4. Vendors Breakdown (shared service, zero N+1)
        $vendors = app(VendorBalanceService::class)->summarize();

        // 5. Recent Feeds
        $recentDeliveries = Delivery::with(['vendor', 'purchaseOrder'])
            ->latest('delivery_date')
            ->latest('id')
            ->take(5)
            ->get();

        $recentInvoices = Invoice::with(['vendor', 'purchaseOrder'])
            ->latest('invoice_date')
            ->latest('id')
            ->take(5)
            ->get();

        return view('livewire.dashboard.spv', [
            'pendingDeliveriesCount' => $pendingDeliveriesCount,
            'pendingInvoicesCount' => $pendingInvoicesCount,
            'unpaidInvoicesCount' => $unpaidInvoicesCount,
            'activePoCount' => $activePoCount,
            'totalPoValue' => $totalPoValue,
            'totalDeliveredValue' => $totalDeliveredValue,
            'totalRemainingValue' => $totalRemainingValue,
            'totalPaidValue' => $totalPaidValue,
            'vendorSummaries' => $vendors,
            'recentDeliveries' => $recentDeliveries,
            'recentInvoices' => $recentInvoices,
        ]);
    }

    private function renderVendorDashboard(User $user): View
    {
        $vendorId = $user->vendor_id;
        $vendor = Vendor::find($vendorId);

        // 1. Active POs
        $activePos = PurchaseOrder::where('vendor_id', $vendorId)
            ->where('status', PoStatus::ACTIVE)
            ->with('poItems.deliveryItems.delivery')
            ->get();

        $totalPoValue = (int) $activePos->sum(fn ($po) => (int) $po->total_amount);
        $totalDeliveredValue = (int) $activePos->sum(fn ($po) => (int) $po->total_amount_delivered);
        $totalRemainingValue = max(0, $totalPoValue - $totalDeliveredValue);

        // 2. Uninvoiced Delivery Items (Ready to bill once DO is created)
        $uninvoicedDeliveryItems = DeliveryItem::query()
            ->whereHas('delivery', function ($q) use ($vendorId) {
                $q->where('vendor_id', $vendorId)
                    ->whereIn('status', [
                        DeliveryStatus::SUBMITTED,
                        DeliveryStatus::CONFIRMED,
                    ]);
            })
            ->where('is_invoiced', false)
            ->with(['delivery', 'poItem'])
            ->get();

        $uninvoicedAmount = (int) $uninvoicedDeliveryItems->sum(function ($item) {
            $qty = (float) ($item->qty_received ?? $item->qty_sent);

            return (int) round($qty * (int) ($item->poItem->unit_price ?? 0));
        });

        // 3. Invoice Metrics
        $invoices = Invoice::where('vendor_id', $vendorId)->get();

        $pendingApprovalAmount = (int) $invoices->where('status', InvoiceStatus::SUBMITTED)
            ->sum(fn (Invoice $i) => $i->remaining_amount);
        $inProcessAmount = (int) $invoices->whereIn('status', [
            InvoiceStatus::APPROVED,
            InvoiceStatus::IN_PAYMENT,
        ])->sum(fn (Invoice $i) => $i->remaining_amount);
        $paidAmount = (int) $invoices->whereNotIn('status', [
            InvoiceStatus::REJECTED,
            InvoiceStatus::VOID,
        ])->sum(fn (Invoice $i) => $i->effective_paid_amount);

        // 4. Recent Deliveries and Invoices
        $recentDeliveries = Delivery::where('vendor_id', $vendorId)
            ->with('purchaseOrder')
            ->latest('delivery_date')
            ->latest('id')
            ->take(5)
            ->get();

        $recentInvoices = Invoice::where('vendor_id', $vendorId)
            ->with('purchaseOrder')
            ->latest('invoice_date')
            ->latest('id')
            ->take(5)
            ->get();

        return view('livewire.dashboard.vendor', [
            'vendor' => $vendor,
            'activePos' => $activePos,
            'totalPoValue' => $totalPoValue,
            'totalRemainingValue' => $totalRemainingValue,
            'uninvoicedCount' => $uninvoicedDeliveryItems->count(),
            'uninvoicedAmount' => $uninvoicedAmount,
            'pendingApprovalAmount' => $pendingApprovalAmount,
            'inProcessAmount' => $inProcessAmount,
            'paidAmount' => $paidAmount,
            'recentDeliveries' => $recentDeliveries,
            'recentInvoices' => $recentInvoices,
        ]);
    }
}
