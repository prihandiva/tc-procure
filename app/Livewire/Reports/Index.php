<?php

namespace App\Livewire\Reports;

use App\Enums\InvoiceStatus;
use App\Enums\PoStatus;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\Vendor;
use App\Services\ReportExportService;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $reportType = 'po'; // po, deliveries, invoices, postings, vendor_balances

    #[Url]
    public string $date_from = '';

    #[Url]
    public string $date_to = '';

    #[Url]
    public string $vendor_id = 'all';

    #[Url]
    public string $status = 'all';

    public function updatingReportType(): void
    {
        $this->status = 'all';
        $this->resetPage();
    }

    public function updatingDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatingDateTo(): void
    {
        $this->resetPage();
    }

    public function updatingVendorId(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function setDateShortcut(string $shortcut): void
    {
        $now = now();
        if ($shortcut === 'today') {
            $this->date_from = $now->format('Y-m-d');
            $this->date_to = $now->format('Y-m-d');
        } elseif ($shortcut === 'this_month') {
            $this->date_from = $now->copy()->startOfMonth()->format('Y-m-d');
            $this->date_to = $now->copy()->endOfMonth()->format('Y-m-d');
        } elseif ($shortcut === 'this_year') {
            $this->date_from = $now->copy()->startOfYear()->format('Y-m-d');
            $this->date_to = $now->copy()->endOfYear()->format('Y-m-d');
        } elseif ($shortcut === 'all') {
            $this->date_from = '';
            $this->date_to = '';
        }
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->date_from = '';
        $this->date_to = '';
        if (! Auth::user()?->isVendor()) {
            $this->vendor_id = 'all';
        }
        $this->status = 'all';
        $this->resetPage();
    }

    public function render(ReportExportService $exportService): View
    {
        $user = Auth::user();
        $isVendor = $user->isVendor();

        if ($isVendor) {
            $this->vendor_id = (string) $user->vendor_id;
        }

        if (! in_array($this->reportType, ['po', 'deliveries', 'invoices', 'vendor_balances'], true)) {
            $this->reportType = 'po';
        }

        $dateRangeInvalid = $this->date_from !== ''
            && $this->date_to !== ''
            && strtotime($this->date_from) !== false
            && strtotime($this->date_to) !== false
            && $this->date_to < $this->date_from;

        $filters = [
            'date_from' => $this->date_from ?: null,
            'date_to' => $this->date_to ?: null,
            'vendor_id' => $this->vendor_id,
            'status' => $this->status,
        ];

        // Overall summary statistics (Strictly scoped by VendorScope if vendor; SQL aggregation for invoices)
        $activePos = PurchaseOrder::where('status', PoStatus::ACTIVE)
            ->with('poItems.deliveryItems.delivery')
            ->get();

        $validInvoiceQuery = Invoice::whereIn('status', [
            InvoiceStatus::SUBMITTED->value,
            InvoiceStatus::APPROVED->value,
            InvoiceStatus::IN_PAYMENT->value,
            InvoiceStatus::PAID->value,
        ]);

        $totalInvoicedValue = (int) (clone $validInvoiceQuery)->sum('total_amount');
        $totalPaidValue = (int) (clone $validInvoiceQuery)
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN paid_amount > 0 THEN paid_amount WHEN status = ? THEN total_amount ELSE 0 END), 0) as paid_sum',
                [InvoiceStatus::PAID->value]
            )
            ->value('paid_sum');

        $stats = [
            'total_po_value' => (int) $activePos->sum(fn ($p) => (int) $p->total_amount),
            'total_delivered_value' => (int) $activePos->sum(fn ($p) => (int) $p->total_amount_delivered),
            'total_invoiced_value' => $totalInvoicedValue,
            'total_paid_value' => $totalPaidValue,
        ];

        // Query preview dataset and paginate for responsive web rendering
        $allRows = collect($exportService->queryData($this->reportType, $filters, $user));
        $perPage = 15;
        $currentPage = $this->getPage();
        $data = new LengthAwarePaginator(
            $allRows->forPage($currentPage, $perPage)->values(),
            $allRows->count(),
            $perPage,
            $currentPage,
            ['path' => request()->url(), 'pageName' => 'page']
        );

        $vendors = $isVendor
            ? collect($user->vendor ? [$user->vendor] : [])
            : Vendor::active()->orderBy('name')->get();

        return view('livewire.reports.index', [
            'data' => $data,
            'stats' => $stats,
            'vendors' => $vendors,
            'isVendor' => $isVendor,
            'reportTitle' => $exportService->getReportTitle($this->reportType),
            'filterDesc' => $exportService->getFilterDescription($filters, $user),
            'dateRangeInvalid' => $dateRangeInvalid,
        ]);
    }
}
