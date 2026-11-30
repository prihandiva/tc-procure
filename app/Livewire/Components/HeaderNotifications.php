<?php

namespace App\Livewire\Components;

use App\Services\ProcurementQueueService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

class HeaderNotifications extends Component
{
    #[On('refresh-notifications')]
    public function refreshNotifications(): void
    {
        // Triggers component re-render when actions occur on the same page
    }

    public function render(ProcurementQueueService $queue): View
    {
        $user = Auth::user();

        if (! $user) {
            return view('livewire.components.header-notifications', [
                'isVendor' => false,
                'totalCount' => 0,
                'counts' => [
                    'incoming_pos' => 0,
                    'pending_dos' => 0,
                    'ready_invoices' => 0,
                    'pending_invoices' => 0,
                    'ready_for_payment' => 0,
                    'total' => 0,
                ],
                'incomingPos' => collect(),
                'pendingDos' => collect(),
                'readyInvoices' => collect(),
                'pendingInvoices' => collect(),
                'readyForPaymentInvoices' => collect(),
            ]);
        }

        $isVendor = $user->isVendor();

        $incomingPos = $queue->readyForDeliveryPos($user, limit: 5);
        $pendingDos = $queue->pendingVerificationDeliveries($user, limit: 5);
        $readyInvoices = $isVendor ? $queue->readyForInvoicingPos($user, limit: 5) : collect();
        $pendingInvoices = $queue->pendingVerificationInvoices($user, limit: 5);
        $readyForPaymentInvoices = $isVendor ? collect() : $queue->readyForPaymentInvoices($user, limit: 5);

        $counts = $queue->headerCounts($user);

        return view('livewire.components.header-notifications', [
            'isVendor' => $isVendor,
            'totalCount' => $counts['total'],
            'counts' => $counts,
            'incomingPos' => $incomingPos,
            'pendingDos' => $pendingDos,
            'readyInvoices' => $readyInvoices,
            'pendingInvoices' => $pendingInvoices,
            'readyForPaymentInvoices' => $readyForPaymentInvoices,
        ]);
    }
}
