<?php

namespace App\Livewire\PaymentRequests;

use App\Models\AuditLog;
use App\Models\PaymentRequest;
use App\Models\PaymentRequestStageLog;
use App\Models\PaymentStage;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class Show extends Component
{
    use WithFileUploads;

    public PaymentRequest $paymentRequest;

    // Stage update
    public ?int $new_stage_id = null;

    public string $stage_notes = '';

    // Document upload
    public mixed $document_file = null;

    public string $document_notes = '';

    public function mount(PaymentRequest $paymentRequest): void
    {
        Gate::authorize('view', $paymentRequest);

        $this->paymentRequest = $paymentRequest->load([
            'currentStage',
            'posting.documents',
            'documents',
            'stageLogs.fromStage',
            'stageLogs.toStage',
            'stageLogs.changer',
            'invoices.vendor',
            'invoices.purchaseOrder',
            'invoices.lines.deliveryItem.delivery',
        ]);

        $this->new_stage_id = $this->paymentRequest->current_stage_id;
    }

    public function updateStage(): void
    {
        Gate::authorize('updateStage', $this->paymentRequest);

        $this->validate([
            'new_stage_id' => ['required', 'exists:payment_stages,id'],
            'stage_notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'new_stage_id.required' => 'Pilih tahapan baru terlebih dahulu.',
            'new_stage_id.exists' => 'Tahapan yang dipilih tidak valid.',
        ]);

        DB::transaction(function () {
            $lockedPr = PaymentRequest::where('id', $this->paymentRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPr->isPosted()) {
                throw new \RuntimeException('Payment Request sudah diposting ke SAP, tahapan tidak dapat diubah lagi.');
            }

            $fromStageId = $lockedPr->current_stage_id;
            $lockedPr->update([
                'current_stage_id' => $this->new_stage_id,
            ]);

            PaymentRequestStageLog::create([
                'payment_request_id' => $lockedPr->id,
                'from_stage_id' => $fromStageId,
                'to_stage_id' => $this->new_stage_id,
                'changed_by' => Auth::id(),
                'notes' => $this->stage_notes,
                'created_at' => now(),
            ]);

            $targetStage = PaymentStage::find($this->new_stage_id);

            AuditLog::log(
                action: 'payment_request.stage_updated',
                auditable: $lockedPr,
                newValues: ['current_stage_id' => $this->new_stage_id, 'notes' => $this->stage_notes],
                oldValues: ['current_stage_id' => $fromStageId],
            );
        });

        $this->stage_notes = '';
        $this->mount($this->paymentRequest->fresh());
        session()->flash('success', 'Tahapan Payment Request berhasil diperbarui.');
    }

    public function uploadDocument(): void
    {
        abort(403, 'Fitur dinonaktifkan (maybe soon to be develop).');
    }

    public function render(): View
    {
        $stages = PaymentStage::active()->ordered()->get();
        $user = Auth::user();

        return view('livewire.payment-requests.show', [
            'stages' => $stages,
            'canManageStage' => ($user->isSuperAdmin() || $user->isSpv()) && ! $this->paymentRequest->isPosted(),
            'isSpv' => $user->isSuperAdmin() || $user->isSpv(),
        ]);
    }
}
