<?php

namespace App\Livewire\PaymentRequests;

use App\Models\PaymentRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $stage_id = 'all';

    public string $posting_status = 'all'; // all | posted | unposted

    public string $date_from = '';

    public string $date_to = '';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStageId(): void
    {
        $this->resetPage();
    }

    public function updatingPostingStatus(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        Gate::authorize('viewAny', PaymentRequest::class);

        return view('livewire.payment-requests.index');
    }
}
