<?php

namespace App\Livewire\Postings;

use App\Models\Posting;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class Show extends Component
{
    use WithFileUploads;

    public Posting $posting;

    public mixed $document_file = null;

    public string $document_notes = '';

    public function mount(Posting $posting): void
    {
        Gate::authorize('view', $posting);

        $this->posting = $posting->load([
            'paymentRequests.invoices.vendor',
            'paymentRequests.invoices.purchaseOrder',
            'paymentRequests.currentStage',
            'documents',
        ]);
    }

    public function uploadDocument(): void
    {
        abort(403, 'Fitur dinonaktifkan (maybe soon to be develop).');
    }

    public function render(): View
    {
        $user = Auth::user();

        // Calculate all invoices across all PRs
        $invoices = $this->posting->paymentRequests
            ->flatMap(fn ($pr) => $pr->invoices)
            ->unique('id');

        $vendors = $invoices->pluck('vendor')->unique('id')->filter();
        $totalPaid = $user->isVendor() ? (int) $invoices->sum('total_amount') : (int) $this->posting->total_paid;

        return view('livewire.postings.show', [
            'invoices' => $invoices,
            'vendors' => $vendors,
            'totalPaid' => $totalPaid,
            'isSpv' => $user->isSuperAdmin() || $user->isSpv(),
            'isVendor' => $user->isVendor(),
        ]);
    }
}
