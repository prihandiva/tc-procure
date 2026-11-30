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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Dashboard extends Component
{
    public string $quickSearch = '';

    public function render(): View
    {
        /** @var User $user */
        $user = Auth::user();
        $quickJump = $this->buildQuickJumpResults($this->quickSearch);

        if ($user->isVendor()) {
            return $this->renderVendorDashboard($user, $quickJump);
        }

        return $this->renderSpvDashboard($quickJump);
    }

    /**
     * @param  array{pos: Collection<int, PurchaseOrder>, deliveries: Collection<int, Delivery>, invoices: Collection<int, Invoice>}  $quickJump
     */
    private function renderSpvDashboard(array $quickJump): View
    {
        // 1. Alert Metrics & Direct Action Shortcuts
        $pendingDeliveries = Delivery::with(['vendor', 'purchaseOrder'])
            ->where('status', DeliveryStatus::SUBMITTED)
            ->latest('delivery_date')
            ->latest('id')
            ->take(4)
            ->get();
        $pendingDeliveriesCount = Delivery::where('status', DeliveryStatus::SUBMITTED)->count();

        $pendingInvoices = Invoice::with(['vendor', 'purchaseOrder', 'invoiceLines.deliveryItem.delivery'])
            ->where('status', InvoiceStatus::SUBMITTED)
            ->latest('invoice_date')
            ->latest('id')
            ->take(4)
            ->get();
        $pendingInvoicesCount = Invoice::where('status', InvoiceStatus::SUBMITTED)->count();

        $readyPaymentInvoices = Invoice::with(['vendor', 'purchaseOrder'])
            ->whereIn('status', [InvoiceStatus::APPROVED, InvoiceStatus::IN_PAYMENT])
            ->latest('invoice_date')
            ->latest('id')
            ->take(4)
            ->get();
        $unpaidInvoicesCount = Invoice::whereIn('status', [
            InvoiceStatus::SUBMITTED,
            InvoiceStatus::APPROVED,
            InvoiceStatus::IN_PAYMENT,
        ])->count();

        // 2. PO Metrics & Newest Active PO Shortcuts
        $activePos = PurchaseOrder::where('status', PoStatus::ACTIVE)
            ->with(['poItems.deliveryItems.delivery', 'vendor'])
            ->latest('po_date')
            ->latest('id')
            ->get();
        $activePoCount = $activePos->count();
        $recentActivePos = $activePos->take(5)->values();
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
            'pendingDeliveries' => $pendingDeliveries,
            'pendingDeliveriesCount' => $pendingDeliveriesCount,
            'pendingInvoices' => $pendingInvoices,
            'pendingInvoicesCount' => $pendingInvoicesCount,
            'readyPaymentInvoices' => $readyPaymentInvoices,
            'unpaidInvoicesCount' => $unpaidInvoicesCount,
            'activePoCount' => $activePoCount,
            'recentActivePos' => $recentActivePos,
            'totalPoValue' => $totalPoValue,
            'totalDeliveredValue' => $totalDeliveredValue,
            'totalRemainingValue' => $totalRemainingValue,
            'totalPaidValue' => $totalPaidValue,
            'vendorSummaries' => $vendors,
            'recentDeliveries' => $recentDeliveries,
            'recentInvoices' => $recentInvoices,
            'quickJump' => $quickJump,
        ]);
    }

    /**
     * @param  array{pos: Collection<int, PurchaseOrder>, deliveries: Collection<int, Delivery>, invoices: Collection<int, Invoice>}  $quickJump
     */
    private function renderVendorDashboard(User $user, array $quickJump): View
    {
        $vendorId = $user->vendor_id;
        $vendor = Vendor::find($vendorId);

        // 1. Active POs (newest first so newly issued POs appear on top)
        $activePos = PurchaseOrder::where('vendor_id', $vendorId)
            ->where('status', PoStatus::ACTIVE)
            ->with('poItems.deliveryItems.delivery')
            ->latest('po_date')
            ->latest('id')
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
            'quickJump' => $quickJump,
        ]);
    }

    /**
     * Quick lookup across active PO, DO, and Invoice records (automatically vendor-scoped via BelongsToVendor).
     *
     * @return array{pos: Collection<int, PurchaseOrder>, deliveries: Collection<int, Delivery>, invoices: Collection<int, Invoice>}
     */
    private function buildQuickJumpResults(string $search): array
    {
        $term = trim($search);

        if ($term === '') {
            return [
                'pos' => collect(),
                'deliveries' => collect(),
                'invoices' => collect(),
            ];
        }

        $numericId = ltrim($term, '#');
        $isNumeric = ctype_digit($numericId);

        $pos = PurchaseOrder::query()
            ->with('vendor')
            ->where(function ($q) use ($term, $numericId, $isNumeric): void {
                $q->where('po_number', 'like', "%{$term}%");
                if ($isNumeric) {
                    $q->orWhere('id', (int) $numericId);
                }
            })
            ->latest('id')
            ->take(4)
            ->get();

        $deliveries = Delivery::query()
            ->with(['vendor', 'purchaseOrder'])
            ->where(function ($q) use ($term, $numericId, $isNumeric): void {
                $q->where('code', 'like', "%{$term}%")
                    ->orWhere('vendor_do_number', 'like', "%{$term}%");
                if ($isNumeric) {
                    $q->orWhere('id', (int) $numericId);
                }
            })
            ->latest('id')
            ->take(4)
            ->get();

        $invoices = Invoice::query()
            ->with(['vendor', 'purchaseOrder'])
            ->where(function ($q) use ($term, $numericId, $isNumeric): void {
                $q->where('invoice_number', 'like', "%{$term}%");
                if ($isNumeric) {
                    $q->orWhere('id', (int) $numericId);
                }
            })
            ->latest('id')
            ->take(4)
            ->get();

        return [
            'pos' => $pos,
            'deliveries' => $deliveries,
            'invoices' => $invoices,
        ];
    }
}
