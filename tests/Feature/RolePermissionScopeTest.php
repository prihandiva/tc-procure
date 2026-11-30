<?php

use App\Enums\DeliveryStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PoStatus;
use App\Livewire\Deliveries\Index as DeliveriesIndex;
use App\Livewire\Deliveries\Show as DeliveryShow;
use App\Livewire\Invoices\Index as InvoicesIndex;
use App\Livewire\Invoices\Show as InvoiceShow;
use App\Livewire\PurchaseOrders\Index as PurchaseOrdersIndex;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\PoItem;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->vendorA = Vendor::factory()->create(['name' => 'Vendor Alpha Catering']);
    $this->vendorB = Vendor::factory()->create(['name' => 'Vendor Beta Catering']);

    $this->superAdmin = User::factory()->superadmin()->create();
    $this->spv = User::factory()->spv()->create();
    $this->vendorUserA = User::factory()->vendor($this->vendorA->id)->create();
    $this->vendorUserB = User::factory()->vendor($this->vendorB->id)->create();

    // PO for Vendor A
    $this->poA = PurchaseOrder::factory()->create([
        'vendor_id' => $this->vendorA->id,
        'po_number' => 'PO-ALPHA-001',
        'status' => PoStatus::ACTIVE,
    ]);
    $this->poItemA = PoItem::factory()->create([
        'purchase_order_id' => $this->poA->id,
        'qty_ordered' => 50,
        'unit_price' => 20000,
    ]);

    // PO for Vendor B
    $this->poB = PurchaseOrder::factory()->create([
        'vendor_id' => $this->vendorB->id,
        'po_number' => 'PO-BETA-002',
        'status' => PoStatus::ACTIVE,
    ]);
    $this->poItemB = PoItem::factory()->create([
        'purchase_order_id' => $this->poB->id,
        'qty_ordered' => 30,
        'unit_price' => 25000,
    ]);

    // Delivery for Vendor A
    $this->delivA = Delivery::factory()->create([
        'purchase_order_id' => $this->poA->id,
        'vendor_id' => $this->vendorA->id,
        'code' => 'DO-ALPHA-001',
        'status' => DeliveryStatus::SUBMITTED,
    ]);
    $this->delivItemA = DeliveryItem::factory()->create([
        'delivery_id' => $this->delivA->id,
        'po_item_id' => $this->poItemA->id,
        'qty_sent' => 20,
    ]);

    // Delivery for Vendor B
    $this->delivB = Delivery::factory()->create([
        'purchase_order_id' => $this->poB->id,
        'vendor_id' => $this->vendorB->id,
        'code' => 'DO-BETA-002',
        'status' => DeliveryStatus::SUBMITTED,
    ]);
    $this->delivItemB = DeliveryItem::factory()->create([
        'delivery_id' => $this->delivB->id,
        'po_item_id' => $this->poItemB->id,
        'qty_sent' => 15,
    ]);

    // Invoice for Vendor A
    $this->invA = Invoice::factory()->create([
        'vendor_id' => $this->vendorA->id,
        'purchase_order_id' => $this->poA->id,
        'invoice_number' => 'INV-ALPHA-001',
        'total_amount' => 400000,
        'status' => InvoiceStatus::SUBMITTED,
    ]);
    InvoiceLine::factory()->create([
        'invoice_id' => $this->invA->id,
        'delivery_item_id' => $this->delivItemA->id,
        'unit_price' => 20000,
        'amount' => 400000,
    ]);

    // Invoice for Vendor B
    $this->invB = Invoice::factory()->create([
        'vendor_id' => $this->vendorB->id,
        'purchase_order_id' => $this->poB->id,
        'invoice_number' => 'INV-BETA-002',
        'total_amount' => 375000,
        'status' => InvoiceStatus::SUBMITTED,
    ]);
    InvoiceLine::factory()->create([
        'invoice_id' => $this->invB->id,
        'delivery_item_id' => $this->delivItemB->id,
        'unit_price' => 25000,
        'amount' => 375000,
    ]);
});

test('superadmin and spv can see all purchase orders while vendor only sees their own', function () {
    // SuperAdmin sees all
    Livewire::actingAs($this->superAdmin)
        ->test(PurchaseOrdersIndex::class)
        ->assertSee('PO-ALPHA-001')
        ->assertSee('PO-BETA-002');

    // SPV sees all
    Livewire::actingAs($this->spv)
        ->test(PurchaseOrdersIndex::class)
        ->assertSee('PO-ALPHA-001')
        ->assertSee('PO-BETA-002');

    // Vendor A only sees PO A
    Livewire::actingAs($this->vendorUserA)
        ->test(PurchaseOrdersIndex::class)
        ->assertSee('PO-ALPHA-001')
        ->assertDontSee('PO-BETA-002');

    // Vendor B only sees PO B
    Livewire::actingAs($this->vendorUserB)
        ->test(PurchaseOrdersIndex::class)
        ->assertSee('PO-BETA-002')
        ->assertDontSee('PO-ALPHA-001');
});

test('superadmin and spv can see all deliveries while vendor only sees their own', function () {
    // SuperAdmin sees all
    Livewire::actingAs($this->superAdmin)
        ->test(DeliveriesIndex::class)
        ->assertSee('DO-ALPHA-001')
        ->assertSee('DO-BETA-002');

    // SPV sees all
    Livewire::actingAs($this->spv)
        ->test(DeliveriesIndex::class)
        ->assertSee('DO-ALPHA-001')
        ->assertSee('DO-BETA-002');

    // Vendor A only sees DO A
    Livewire::actingAs($this->vendorUserA)
        ->test(DeliveriesIndex::class)
        ->assertSee('DO-ALPHA-001')
        ->assertDontSee('DO-BETA-002');

    // Vendor B only sees DO B
    Livewire::actingAs($this->vendorUserB)
        ->test(DeliveriesIndex::class)
        ->assertSee('DO-BETA-002')
        ->assertDontSee('DO-ALPHA-001');
});

test('superadmin and spv can see all invoices while vendor only sees their own', function () {
    // SuperAdmin sees all
    Livewire::actingAs($this->superAdmin)
        ->test(InvoicesIndex::class)
        ->assertSee('INV-ALPHA-001')
        ->assertSee('INV-BETA-002');

    // SPV sees all
    Livewire::actingAs($this->spv)
        ->test(InvoicesIndex::class)
        ->assertSee('INV-ALPHA-001')
        ->assertSee('INV-BETA-002');

    // Vendor A only sees Invoice A
    Livewire::actingAs($this->vendorUserA)
        ->test(InvoicesIndex::class)
        ->assertSee('INV-ALPHA-001')
        ->assertDontSee('INV-BETA-002');

    // Vendor B only sees Invoice B
    Livewire::actingAs($this->vendorUserB)
        ->test(InvoicesIndex::class)
        ->assertSee('INV-BETA-002')
        ->assertDontSee('INV-ALPHA-001');
});

test('po creation is restricted to spv and superadmin, vendor is forbidden', function () {
    $this->actingAs($this->spv)
        ->get(route('purchase-orders.create'))
        ->assertOk();

    $this->actingAs($this->superAdmin)
        ->get(route('purchase-orders.create'))
        ->assertOk();

    $this->actingAs($this->vendorUserA)
        ->get(route('purchase-orders.create'))
        ->assertForbidden();
});

test('do creation is restricted to vendor, spv is forbidden', function () {
    $this->actingAs($this->vendorUserA)
        ->get(route('deliveries.create'))
        ->assertOk();

    $this->actingAs($this->spv)
        ->get(route('deliveries.create'))
        ->assertForbidden();
});

test('invoice creation is restricted to vendor, spv is forbidden', function () {
    $this->actingAs($this->vendorUserA)
        ->get(route('invoices.create'))
        ->assertOk();

    $this->actingAs($this->spv)
        ->get(route('invoices.create'))
        ->assertForbidden();
});

test('do verification can only be performed by spv and superadmin, vendor is forbidden', function () {
    // SPV can confirm
    Livewire::actingAs($this->spv)
        ->test(DeliveryShow::class, ['delivery' => $this->delivA])
        ->call('confirmDelivery')
        ->assertHasNoErrors();

    expect($this->delivA->fresh()->isConfirmed())->toBeTrue();

    // Vendor cannot confirm
    Livewire::actingAs($this->vendorUserB)
        ->test(DeliveryShow::class, ['delivery' => $this->delivB])
        ->call('confirmDelivery')
        ->assertForbidden();

    expect($this->delivB->fresh()->isSubmitted())->toBeTrue();
});

test('invoice payment proof upload and payment can only be done by spv or superadmin', function () {
    Storage::fake('local');
    // Confirm delivery first so invoice can be approved and paid
    $this->delivA->update(['status' => DeliveryStatus::CONFIRMED]);
    $this->delivItemA->update(['qty_received' => 20]);
    $this->invA->update(['status' => InvoiceStatus::APPROVED]);

    $proof = UploadedFile::fake()->create('bukti_bayar.pdf', 100, 'application/pdf');

    // Vendor cannot record payment
    Livewire::actingAs($this->vendorUserA)
        ->test(InvoiceShow::class, ['invoice' => $this->invA])
        ->set('pay_amount', 400000)
        ->set('payment_date', '2026-11-30')
        ->set('payment_proof', $proof)
        ->call('recordPayment')
        ->assertForbidden();

    // SPV can record payment
    Livewire::actingAs($this->spv)
        ->test(InvoiceShow::class, ['invoice' => $this->invA])
        ->set('pay_amount', 400000)
        ->set('payment_date', '2026-11-30')
        ->set('payment_proof', $proof)
        ->call('recordPayment')
        ->assertHasNoErrors();

    expect($this->invA->fresh()->isPaid())->toBeTrue();
});
