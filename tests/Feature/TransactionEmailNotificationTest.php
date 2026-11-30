<?php

use App\Enums\DeliveryStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PoStatus;
use App\Livewire\Deliveries\Create as DeliveryCreate;
use App\Livewire\Deliveries\Show as DeliveryShow;
use App\Livewire\Invoices\Create as InvoiceCreate;
use App\Livewire\Invoices\Show as InvoiceShow;
use App\Livewire\PurchaseOrders\Create as PurchaseOrderCreate;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Invoice;
use App\Models\Item;
use App\Models\PoItem;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\Vendor;
use App\Notifications\TransactionActivityNotification;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('creating purchase order sends email notification to target vendor users only', function () {
    Notification::fake();

    $spv = User::factory()->spv()->create(['email' => 'spv@test.local']);
    $vendorA = Vendor::factory()->create(['name' => 'Vendor Target']);
    $vendorB = Vendor::factory()->create(['name' => 'Vendor Lain']);

    $vendorUserA = User::factory()->vendor($vendorA->id)->create(['email' => 'vendor-a@test.local']);
    $inactiveVendorUserA = User::factory()->vendor($vendorA->id)->create(['email' => 'inactive@test.local', 'is_active' => false]);
    $vendorUserB = User::factory()->vendor($vendorB->id)->create(['email' => 'vendor-b@test.local']);

    $item = Item::factory()->create(['name' => 'Snack Box', 'unit' => 'box', 'default_price' => 15000]);

    Livewire::actingAs($spv)
        ->test(PurchaseOrderCreate::class)
        ->set('po_number', 'PO-EMAIL-001')
        ->set('type', 'po')
        ->set('vendor_id', $vendorA->id)
        ->set('po_date', '2026-11-27')
        ->set('items', [
            [
                'item_id' => $item->id,
                'item_name' => $item->name,
                'unit' => $item->unit,
                'qty_ordered' => 10,
                'unit_price' => 15000,
                'subtotal' => 150000,
            ],
        ])
        ->call('save')
        ->assertHasNoErrors();

    Notification::assertSentTo(
        $vendorUserA,
        TransactionActivityNotification::class,
        fn (TransactionActivityNotification $n) => $n->eventType === 'po.created'
            && str_contains($n->subjectLine, 'PO-EMAIL-001')
    );

    Notification::assertNotSentTo($inactiveVendorUserA, TransactionActivityNotification::class);
    Notification::assertNotSentTo($vendorUserB, TransactionActivityNotification::class);
    Notification::assertNotSentTo($spv, TransactionActivityNotification::class);
});

test('creating delivery sends email to spv and confirming or rejecting delivery sends email to vendor', function () {
    Notification::fake();

    $spv = User::factory()->spv()->create(['email' => 'spv@test.local']);
    $vendor = Vendor::factory()->create(['name' => 'CV Catering']);
    $vendorUser = User::factory()->vendor($vendor->id)->create(['email' => 'vendor@test.local']);

    $po = PurchaseOrder::factory()->create([
        'vendor_id' => $vendor->id,
        'po_number' => 'PO-DO-EMAIL',
        'status' => PoStatus::ACTIVE,
    ]);
    $poItem = PoItem::factory()->create([
        'purchase_order_id' => $po->id,
        'qty_ordered' => 50,
        'unit_price' => 10000,
    ]);

    // 1. Vendor creates DO -> email sent to SPV
    Livewire::actingAs($vendorUser)
        ->test(DeliveryCreate::class)
        ->set('purchase_order_id', $po->id)
        ->set('delivery_date', '2026-11-27')
        ->set('items', [
            [
                'po_item_id' => $poItem->id,
                'item_name' => $poItem->item_name,
                'unit' => $poItem->unit,
                'qty_remaining' => 50,
                'qty_sent' => 20,
                'training_name' => 'Batch 1',
                'needed_date' => '2026-11-27',
                'variant_note' => '',
            ],
        ])
        ->call('save')
        ->assertHasNoErrors();

    $delivery = Delivery::latest('id')->first();

    Notification::assertSentTo(
        $spv,
        TransactionActivityNotification::class,
        fn (TransactionActivityNotification $n) => $n->eventType === 'delivery.created'
            && str_contains($n->subjectLine, $delivery->code)
    );
    Notification::assertNotSentTo($vendorUser, TransactionActivityNotification::class);

    // 2. SPV confirms DO -> email sent to Vendor
    Notification::fake();
    $delivItem = $delivery->deliveryItems->first();

    Livewire::actingAs($spv)
        ->test(DeliveryShow::class, ['delivery' => $delivery])
        ->set("receivedQuantities.{$delivItem->id}", 20)
        ->call('confirmDelivery')
        ->assertHasNoErrors();

    Notification::assertSentTo(
        $vendorUser,
        TransactionActivityNotification::class,
        fn (TransactionActivityNotification $n) => $n->eventType === 'delivery.confirmed'
    );

    // 3. SPV rejects another DO -> email sent to Vendor
    Notification::fake();
    $delivery2 = Delivery::factory()->create([
        'purchase_order_id' => $po->id,
        'vendor_id' => $vendor->id,
        'code' => 'DO-REJECT-EMAIL',
        'status' => DeliveryStatus::SUBMITTED,
    ]);
    DeliveryItem::factory()->create([
        'delivery_id' => $delivery2->id,
        'po_item_id' => $poItem->id,
        'qty_sent' => 10,
    ]);

    Livewire::actingAs($spv)
        ->test(DeliveryShow::class, ['delivery' => $delivery2])
        ->set('reject_reason', 'Kemasan rusak saat tiba')
        ->call('rejectDelivery')
        ->assertHasNoErrors();

    Notification::assertSentTo(
        $vendorUser,
        TransactionActivityNotification::class,
        fn (TransactionActivityNotification $n) => $n->eventType === 'delivery.rejected'
    );
});

test('creating invoice sends email to spv and paying or approving or rejecting invoice sends email to vendor', function () {
    Notification::fake();

    $spv = User::factory()->spv()->create(['email' => 'spv@test.local']);
    $vendor = Vendor::factory()->create(['name' => 'CV Catering']);
    $vendorUser = User::factory()->vendor($vendor->id)->create(['email' => 'vendor@test.local']);

    $po = PurchaseOrder::factory()->create([
        'vendor_id' => $vendor->id,
        'po_number' => 'PO-INV-EMAIL',
        'status' => PoStatus::ACTIVE,
    ]);
    $poItem = PoItem::factory()->create([
        'purchase_order_id' => $po->id,
        'qty_ordered' => 30,
        'unit_price' => 10000,
    ]);
    $delivery = Delivery::factory()->create([
        'purchase_order_id' => $po->id,
        'vendor_id' => $vendor->id,
        'status' => DeliveryStatus::SUBMITTED,
    ]);
    $delivItem = DeliveryItem::factory()->create([
        'delivery_id' => $delivery->id,
        'po_item_id' => $poItem->id,
        'qty_sent' => 15,
        'qty_received' => null,
        'is_invoiced' => false,
    ]);

    // 1. Vendor creates Invoice -> email sent to SPV
    Livewire::actingAs($vendorUser)
        ->test(InvoiceCreate::class)
        ->set('purchase_order_id', $po->id)
        ->set('invoice_number', 'INV-EMAIL-001')
        ->set('invoice_date', '2026-11-27')
        ->set('selected_item_ids', [$delivItem->id])
        ->call('save')
        ->assertHasNoErrors();

    $invoice = Invoice::where('invoice_number', 'INV-EMAIL-001')->first();

    Notification::assertSentTo(
        $spv,
        TransactionActivityNotification::class,
        fn (TransactionActivityNotification $n) => $n->eventType === 'invoice.created'
            && str_contains($n->subjectLine, 'INV-EMAIL-001')
    );

    // 2. SPV confirms Delivery before approving & paying Invoice
    $delivery->update([
        'status' => DeliveryStatus::CONFIRMED,
        'confirmed_by' => $spv->id,
        'confirmed_at' => now(),
    ]);
    $delivItem->update(['qty_received' => 15]);

    // 3. SPV approves Invoice -> email sent to Vendor
    Notification::fake();
    Livewire::actingAs($spv)
        ->test(InvoiceShow::class, ['invoice' => $invoice])
        ->call('approveInvoice')
        ->assertHasNoErrors();

    Notification::assertSentTo(
        $vendorUser,
        TransactionActivityNotification::class,
        fn (TransactionActivityNotification $n) => $n->eventType === 'invoice.approved'
    );

    // 3. SPV pays Invoice -> email sent to Vendor
    Notification::fake();
    Livewire::actingAs($spv)
        ->test(InvoiceShow::class, ['invoice' => $invoice])
        ->set('pay_amount', 150000)
        ->set('payment_date', '2026-11-27')
        ->set('payment_notes', 'Transfer lunas')
        ->call('recordPayment')
        ->assertHasNoErrors();

    Notification::assertSentTo(
        $vendorUser,
        TransactionActivityNotification::class,
        fn (TransactionActivityNotification $n) => $n->eventType === 'invoice.paid'
            && str_contains($n->subjectLine, 'Lunas')
    );

    // 4. SPV rejects another Invoice -> email sent to Vendor
    Notification::fake();
    $invoice2 = Invoice::factory()->create([
        'vendor_id' => $vendor->id,
        'purchase_order_id' => $po->id,
        'invoice_number' => 'INV-EMAIL-REJ',
        'status' => InvoiceStatus::SUBMITTED,
    ]);

    Livewire::actingAs($spv)
        ->test(InvoiceShow::class, ['invoice' => $invoice2])
        ->set('reject_reason', 'Nominal tidak sesuai DO')
        ->call('rejectInvoice')
        ->assertHasNoErrors();

    Notification::assertSentTo(
        $vendorUser,
        TransactionActivityNotification::class,
        fn (TransactionActivityNotification $n) => $n->eventType === 'invoice.rejected'
    );
});
