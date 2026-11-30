<?php

use App\Livewire\PaymentRequests\Create as PaymentRequestCreate;
use App\Livewire\PaymentRequests\Show as PaymentRequestShow;
use App\Livewire\PaymentStages\Index as PaymentStagesIndex;
use App\Livewire\Postings\Create as PostingCreate;
use App\Livewire\Postings\Show as PostingShow;
use App\Models\Invoice;
use App\Models\PaymentRequest;
use App\Models\PaymentStage;
use App\Models\Posting;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\Vendor;
use Livewire\Livewire;

test('disabled features show maybe soon to be develop notice in sidebar and pages', function () {
    $superadmin = User::factory()->superadmin()->create();
    $spv = User::factory()->spv()->create();
    $vendor = Vendor::factory()->create();
    $vendorUser = User::factory()->vendor($vendor->id)->create();

    $this->actingAs($superadmin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('maybe soon to be develop')
        ->assertSee('disabled-nav-payment-requests', false)
        ->assertSee('disabled-nav-postings', false)
        ->assertSee('disabled-nav-payment-stages', false);

    $this->actingAs($spv)
        ->get(route('payment-requests.index'))
        ->assertOk()
        ->assertSee('maybe soon to be develop');

    $this->actingAs($spv)
        ->get(route('postings.index'))
        ->assertOk()
        ->assertSee('maybe soon to be develop');

    $this->actingAs($superadmin)
        ->get(route('payment-stages.index'))
        ->assertOk()
        ->assertSee('maybe soon to be develop');

    $this->actingAs($vendorUser)
        ->get(route('postings.index'))
        ->assertOk()
        ->assertSee('maybe soon to be develop');
});

test('payment request, posting, and payment stage creation and mutations are disabled', function () {
    $superadmin = User::factory()->superadmin()->create();
    $spv = User::factory()->spv()->create();
    $vendor = Vendor::factory()->create();
    $userVendor = User::factory()->vendor($vendor->id)->create();
    $stage1 = PaymentStage::factory()->create(['name' => 'Proses ACC', 'sort_order' => 1]);
    $stage2 = PaymentStage::factory()->create(['name' => 'Proses Finance', 'sort_order' => 2]);
    $pr = PaymentRequest::factory()->create(['current_stage_id' => $stage1->id]);
    $posting = Posting::factory()->create();

    // Creation routes forbidden for all roles
    foreach ([$superadmin, $spv, $userVendor] as $actor) {
        $this->actingAs($actor)->get(route('payment-requests.create'))->assertForbidden();
        $this->actingAs($actor)->get(route('postings.create'))->assertForbidden();
    }

    Livewire::actingAs($spv)
        ->test(PaymentRequestCreate::class)
        ->assertForbidden();

    Livewire::actingAs($spv)
        ->test(PostingCreate::class)
        ->assertForbidden();

    Livewire::actingAs($spv)
        ->test(PaymentRequestShow::class, ['paymentRequest' => $pr])
        ->set('new_stage_id', $stage2->id)
        ->call('updateStage')
        ->assertForbidden();

    Livewire::actingAs($spv)
        ->test(PaymentRequestShow::class, ['paymentRequest' => $pr])
        ->call('uploadDocument')
        ->assertForbidden();

    Livewire::actingAs($spv)
        ->test(PostingShow::class, ['posting' => $posting])
        ->call('uploadDocument')
        ->assertForbidden();

    Livewire::actingAs($superadmin)
        ->test(PaymentStagesIndex::class)
        ->call('create')
        ->assertForbidden();
});

test('vendor can view disabled notice on payment request and posting routes scoped to their vendor', function () {
    $vendorA = Vendor::factory()->create(['name' => 'Vendor A']);
    $vendorB = Vendor::factory()->create(['name' => 'Vendor B']);

    $userVendorA = User::factory()->vendor($vendorA->id)->create();

    $poA = PurchaseOrder::factory()->create(['vendor_id' => $vendorA->id]);
    $poB = PurchaseOrder::factory()->create(['vendor_id' => $vendorB->id]);

    $invA = Invoice::factory()->approved()->create(['vendor_id' => $vendorA->id, 'purchase_order_id' => $poA->id]);
    $invB = Invoice::factory()->approved()->create(['vendor_id' => $vendorB->id, 'purchase_order_id' => $poB->id]);

    $prA = PaymentRequest::factory()->create();
    $prA->invoices()->attach($invA->id);

    $prB = PaymentRequest::factory()->create();
    $prB->invoices()->attach($invB->id);

    $this->actingAs($userVendorA)
        ->get(route('payment-requests.show', $prA))
        ->assertOk()
        ->assertSee('maybe soon to be develop');

    $this->actingAs($userVendorA)
        ->get(route('payment-requests.show', $prB))
        ->assertForbidden();
});
