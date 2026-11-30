<?php

use App\Enums\DeliveryStatus;
use App\Enums\DocumentType;
use App\Enums\InvoiceStatus;
use App\Enums\PoStatus;
use App\Livewire\Invoices\Create as InvoiceCreate;
use App\Livewire\Invoices\Show as InvoiceShow;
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

test('vendor can create invoice combining multiple confirmed deliveries from different dates', function () {
    Storage::fake('local');

    $vendor = Vendor::factory()->create(['name' => 'CV Yulia Catering']);
    $vendorUser = User::factory()->vendor($vendor->id)->create();

    $po = PurchaseOrder::factory()->create([
        'vendor_id' => $vendor->id,
        'po_number' => '47157028',
    ]);

    $poItem1 = PoItem::factory()->create([
        'purchase_order_id' => $po->id,
        'item_name' => 'Snack Basah',
        'unit_price' => 3500,
    ]);

    $poItem2 = PoItem::factory()->create([
        'purchase_order_id' => $po->id,
        'item_name' => 'Ongkos Kirim',
        'unit_price' => 25000,
    ]);

    // Delivery 1 (Date: 2026-11-01)
    $delivery1 = Delivery::factory()->confirmed()->create([
        'purchase_order_id' => $po->id,
        'vendor_id' => $vendor->id,
        'delivery_date' => '2026-11-01',
    ]);
    $delivItem1 = DeliveryItem::factory()->create([
        'delivery_id' => $delivery1->id,
        'po_item_id' => $poItem1->id,
        'qty_sent' => 20.00,
        'qty_received' => 20.00,
        'is_invoiced' => false,
    ]);

    // Delivery 2 (Date: 2026-11-02)
    $delivery2 = Delivery::factory()->confirmed()->create([
        'purchase_order_id' => $po->id,
        'vendor_id' => $vendor->id,
        'delivery_date' => '2026-11-02',
    ]);
    $delivItem2 = DeliveryItem::factory()->create([
        'delivery_id' => $delivery2->id,
        'po_item_id' => $poItem1->id,
        'qty_sent' => 30.00,
        'qty_received' => 30.00,
        'is_invoiced' => false,
    ]);
    $delivItem3 = DeliveryItem::factory()->create([
        'delivery_id' => $delivery2->id,
        'po_item_id' => $poItem2->id,
        'qty_sent' => 1.00,
        'qty_received' => 1.00,
        'is_invoiced' => false,
    ]);

    $file = UploadedFile::fake()->create('inv_yulia_nov_01.pdf', 300, 'application/pdf');

    $this->actingAs($vendorUser);

    Livewire::test(InvoiceCreate::class)
        ->set('purchase_order_id', $po->id)
        ->set('invoice_number', 'INV/YULIA/2026/01')
        ->set('invoice_date', '2026-11-03')
        ->set('document_file', $file)
        ->set('selected_item_ids', [$delivItem1->id, $delivItem2->id, $delivItem3->id])
        ->call('save')
        ->assertHasNoErrors();

    // Expected total: (20 * 3500) + (30 * 3500) + (1 * 25000) = 70.000 + 105.000 + 25.000 = 200.000
    $invoice = Invoice::where('invoice_number', 'INV/YULIA/2026/01')->first();
    expect($invoice)->not->toBeNull()
        ->and($invoice->total_amount)->toBe(200000)
        ->and($invoice->status)->toBe(InvoiceStatus::SUBMITTED)
        ->and($invoice->invoiceLines)->toHaveCount(3)
        ->and($invoice->documents)->toHaveCount(1)
        ->and($invoice->documents->first()->type)->toBe(DocumentType::INVOICE);

    // Rule: Delivery items are now marked as invoiced
    expect($delivItem1->fresh()->is_invoiced)->toBeTrue()
        ->and($delivItem2->fresh()->is_invoiced)->toBeTrue()
        ->and($delivItem3->fresh()->is_invoiced)->toBeTrue();
});

test('double-billing prevention blocks invoicing an already invoiced delivery item', function () {
    $vendor = Vendor::factory()->create();
    $vendorUser = User::factory()->vendor($vendor->id)->create();

    $po = PurchaseOrder::factory()->create(['vendor_id' => $vendor->id]);
    $poItem = PoItem::factory()->create(['purchase_order_id' => $po->id, 'unit_price' => 5000]);

    $delivery = Delivery::factory()->confirmed()->create(['purchase_order_id' => $po->id, 'vendor_id' => $vendor->id]);
    $delivItem = DeliveryItem::factory()->create([
        'delivery_id' => $delivery->id,
        'po_item_id' => $poItem->id,
        'qty_received' => 10.00,
        'is_invoiced' => true, // Already invoiced!
    ]);

    $this->actingAs($vendorUser);

    Livewire::test(InvoiceCreate::class)
        ->set('purchase_order_id', $po->id)
        ->set('invoice_number', 'INV-DOUBLE-TEST')
        ->set('invoice_date', '2026-11-03')
        ->set('selected_item_ids', [$delivItem->id])
        ->call('save')
        ->assertHasErrors(['selected_item_ids']);

    expect(Invoice::where('invoice_number', 'INV-DOUBLE-TEST')->exists())->toBeFalse();
});

test('vendor can create invoice immediately after delivery is submitted without waiting for spv confirmation', function () {
    $vendor = Vendor::factory()->create();
    $vendorUser = User::factory()->vendor($vendor->id)->create();

    $po = PurchaseOrder::factory()->create(['vendor_id' => $vendor->id]);
    $poItem = PoItem::factory()->create(['purchase_order_id' => $po->id, 'unit_price' => 5000]);

    // Delivery is still SUBMITTED (not confirmed yet)
    $delivery = Delivery::factory()->create([
        'purchase_order_id' => $po->id,
        'vendor_id' => $vendor->id,
        'status' => DeliveryStatus::SUBMITTED,
    ]);
    $delivItem = DeliveryItem::factory()->create([
        'delivery_id' => $delivery->id,
        'po_item_id' => $poItem->id,
        'qty_sent' => 10.00,
        'qty_received' => null,
        'is_invoiced' => false,
    ]);

    $this->actingAs($vendorUser);

    Livewire::test(InvoiceCreate::class)
        ->set('purchase_order_id', $po->id)
        ->set('invoice_number', 'INV-AFTER-DO')
        ->set('invoice_date', '2026-11-03')
        ->set('selected_item_ids', [$delivItem->id])
        ->call('save')
        ->assertHasNoErrors();

    $invoice = Invoice::where('invoice_number', 'INV-AFTER-DO')->first();
    expect($invoice)->not->toBeNull()
        ->and($invoice->total_amount)->toBe(50000)
        ->and($invoice->isThreeWayMatched())->toBeTrue()
        ->and($delivItem->fresh()->is_invoiced)->toBeTrue();
});

test('rejected delivery items cannot be invoiced', function () {
    $vendor = Vendor::factory()->create();
    $vendorUser = User::factory()->vendor($vendor->id)->create();

    $po = PurchaseOrder::factory()->create(['vendor_id' => $vendor->id]);
    $poItem = PoItem::factory()->create(['purchase_order_id' => $po->id, 'unit_price' => 5000]);

    $delivery = Delivery::factory()->create([
        'purchase_order_id' => $po->id,
        'vendor_id' => $vendor->id,
        'status' => DeliveryStatus::REJECTED,
    ]);
    $delivItem = DeliveryItem::factory()->create([
        'delivery_id' => $delivery->id,
        'po_item_id' => $poItem->id,
        'qty_sent' => 10.00,
        'is_invoiced' => false,
    ]);

    $this->actingAs($vendorUser);

    Livewire::test(InvoiceCreate::class)
        ->set('purchase_order_id', $po->id)
        ->set('invoice_number', 'INV-REJECTED-DO')
        ->set('invoice_date', '2026-11-03')
        ->set('selected_item_ids', [$delivItem->id])
        ->call('save')
        ->assertHasErrors(['selected_item_ids']);
});

test('only vendor can create invoice and spv or superadmin are forbidden from creating invoice', function () {
    $spv = User::factory()->spv()->create();
    $superadmin = User::factory()->superadmin()->create();

    $this->actingAs($spv)
        ->get(route('invoices.create'))
        ->assertForbidden();

    $this->actingAs($superadmin)
        ->get(route('invoices.create'))
        ->assertForbidden();
});

test('spv can pay invoice partially and then pay remaining amount to mark invoice paid', function () {
    Storage::fake('local');

    $vendor = Vendor::factory()->create();
    $spv = User::factory()->spv()->create();
    $po = PurchaseOrder::factory()->create(['vendor_id' => $vendor->id]);

    $invoice = Invoice::factory()->create([
        'vendor_id' => $vendor->id,
        'purchase_order_id' => $po->id,
        'invoice_number' => 'INV-PAY-001',
        'total_amount' => 500000,
        'status' => InvoiceStatus::SUBMITTED,
    ]);

    $proof1 = UploadedFile::fake()->create('bukti_termin_1.pdf', 150, 'application/pdf');

    $this->actingAs($spv);

    // 1. Partial payment of 200.000
    Livewire::test(InvoiceShow::class, ['invoice' => $invoice])
        ->set('pay_amount', 200000)
        ->set('payment_date', '2026-11-27')
        ->set('payment_notes', 'Pembayaran termin 1')
        ->set('payment_proof', $proof1)
        ->call('recordPayment')
        ->assertHasNoErrors();

    $invoice->refresh();
    expect($invoice->status)->toBe(InvoiceStatus::IN_PAYMENT)
        ->and($invoice->paid_amount)->toBe(200000)
        ->and($invoice->remaining_amount)->toBe(300000)
        ->and($invoice->payments)->toHaveCount(1)
        ->and($invoice->documents)->toHaveCount(1);

    // 2. Overpayment exceeding remaining 300.000 fails validation
    Livewire::test(InvoiceShow::class, ['invoice' => $invoice])
        ->set('pay_amount', 350000)
        ->set('payment_date', '2026-11-28')
        ->call('recordPayment')
        ->assertHasErrors(['pay_amount']);

    // 3. Final payment of 300.000 marks invoice PAID
    Livewire::test(InvoiceShow::class, ['invoice' => $invoice])
        ->set('pay_amount', 300000)
        ->set('payment_date', '2026-11-28')
        ->set('payment_notes', 'Pelunasan')
        ->call('recordPayment')
        ->assertHasNoErrors();

    $invoice->refresh();
    expect($invoice->status)->toBe(InvoiceStatus::PAID)
        ->and($invoice->paid_amount)->toBe(500000)
        ->and($invoice->remaining_amount)->toBe(0)
        ->and($invoice->payments)->toHaveCount(2);
});

test('vendor cannot record payment on invoice', function () {
    $vendor = Vendor::factory()->create();
    $vendorUser = User::factory()->vendor($vendor->id)->create();
    $po = PurchaseOrder::factory()->create(['vendor_id' => $vendor->id]);

    $invoice = Invoice::factory()->create([
        'vendor_id' => $vendor->id,
        'purchase_order_id' => $po->id,
        'total_amount' => 150000,
        'status' => InvoiceStatus::SUBMITTED,
    ]);

    Livewire::actingAs($vendorUser)
        ->test(InvoiceShow::class, ['invoice' => $invoice])
        ->set('pay_amount', 150000)
        ->set('payment_date', '2026-11-27')
        ->call('recordPayment')
        ->assertForbidden();
});

test('3-way match validation verifies price, qty, and invoice uniqueness', function () {
    $vendor = Vendor::factory()->create();
    $spv = User::factory()->spv()->create();

    $po = PurchaseOrder::factory()->create(['vendor_id' => $vendor->id]);
    $poItem = PoItem::factory()->create(['purchase_order_id' => $po->id, 'unit_price' => 3500]);

    $delivery = Delivery::factory()->confirmed()->create(['purchase_order_id' => $po->id, 'vendor_id' => $vendor->id]);
    $delivItem = DeliveryItem::factory()->create([
        'delivery_id' => $delivery->id,
        'po_item_id' => $poItem->id,
        'qty_received' => 20.00,
    ]);

    $invoice = Invoice::factory()->create([
        'vendor_id' => $vendor->id,
        'purchase_order_id' => $po->id,
        'invoice_number' => 'INV-MATCH-VALID',
        'status' => InvoiceStatus::SUBMITTED,
        'total_amount' => 70000,
    ]);

    InvoiceLine::factory()->create([
        'invoice_id' => $invoice->id,
        'delivery_item_id' => $delivItem->id,
        'qty' => 20.00, // Matches DO received
        'unit_price' => 3500, // Matches PO unit price
        'amount' => 70000,
    ]);

    expect($invoice->checkPriceMatch())->toBeTrue()
        ->and($invoice->checkQuantityMatch())->toBeTrue()
        ->and($invoice->hasDuplicateDeliveryItems())->toBeFalse()
        ->and($invoice->isThreeWayMatched())->toBeTrue();
});

test('multiple partial invoices sharing the same po number pass 3-way match while double-billed delivery items fail', function () {
    $vendor = Vendor::factory()->create();
    $po = PurchaseOrder::factory()->create([
        'vendor_id' => $vendor->id,
        'po_number' => '47157028',
    ]);
    $poItem = PoItem::factory()->create(['purchase_order_id' => $po->id, 'unit_price' => 5000]);

    $deliv1 = Delivery::factory()->confirmed()->create(['purchase_order_id' => $po->id, 'vendor_id' => $vendor->id]);
    $delivItem1 = DeliveryItem::factory()->create([
        'delivery_id' => $deliv1->id,
        'po_item_id' => $poItem->id,
        'qty_sent' => 10.00,
        'qty_received' => 10.00,
    ]);

    $deliv2 = Delivery::factory()->confirmed()->create(['purchase_order_id' => $po->id, 'vendor_id' => $vendor->id]);
    $delivItem2 = DeliveryItem::factory()->create([
        'delivery_id' => $deliv2->id,
        'po_item_id' => $poItem->id,
        'qty_sent' => 15.00,
        'qty_received' => 15.00,
    ]);

    // Two distinct partial invoices both using PO number 47157028
    $invoice1 = Invoice::factory()->create([
        'vendor_id' => $vendor->id,
        'purchase_order_id' => $po->id,
        'invoice_number' => '47157028',
        'status' => InvoiceStatus::APPROVED,
        'total_amount' => 50000,
    ]);
    InvoiceLine::factory()->create([
        'invoice_id' => $invoice1->id,
        'delivery_item_id' => $delivItem1->id,
        'qty' => 10.00,
        'unit_price' => 5000,
        'amount' => 50000,
    ]);

    $invoice2 = Invoice::factory()->create([
        'vendor_id' => $vendor->id,
        'purchase_order_id' => $po->id,
        'invoice_number' => '47157028',
        'status' => InvoiceStatus::SUBMITTED,
        'total_amount' => 75000,
    ]);
    InvoiceLine::factory()->create([
        'invoice_id' => $invoice2->id,
        'delivery_item_id' => $delivItem2->id,
        'qty' => 15.00,
        'unit_price' => 5000,
        'amount' => 75000,
    ]);

    expect($invoice2->hasDuplicateDeliveryItems())->toBeFalse()
        ->and($invoice2->isThreeWayMatched())->toBeTrue();

    // Double-billing the exact same delivery item triggers anomaly
    $invoiceDouble = Invoice::factory()->create([
        'vendor_id' => $vendor->id,
        'purchase_order_id' => $po->id,
        'invoice_number' => '47157028-DUP',
        'status' => InvoiceStatus::SUBMITTED,
        'total_amount' => 50000,
    ]);
    InvoiceLine::factory()->create([
        'invoice_id' => $invoiceDouble->id,
        'delivery_item_id' => $delivItem1->id,
        'qty' => 10.00,
        'unit_price' => 5000,
        'amount' => 50000,
    ]);

    expect($invoiceDouble->hasDuplicateDeliveryItems())->toBeTrue()
        ->and($invoiceDouble->isThreeWayMatched())->toBeFalse();
});

test('spv can approve invoice and transition status to approved', function () {
    $vendor = Vendor::factory()->create();
    $spv = User::factory()->spv()->create();

    $invoice = Invoice::factory()->create([
        'vendor_id' => $vendor->id,
        'status' => InvoiceStatus::SUBMITTED,
    ]);

    $this->actingAs($spv);

    Livewire::test(InvoiceShow::class, ['invoice' => $invoice])
        ->call('approveInvoice')
        ->assertHasNoErrors();

    expect($invoice->fresh()->isApproved())->toBeTrue();
});

test('spv can reject invoice with reason which unlocks delivery items for revision', function () {
    $vendor = Vendor::factory()->create();
    $spv = User::factory()->spv()->create();

    $po = PurchaseOrder::factory()->create(['vendor_id' => $vendor->id]);
    $poItem = PoItem::factory()->create(['purchase_order_id' => $po->id]);

    $delivery = Delivery::factory()->confirmed()->create(['purchase_order_id' => $po->id, 'vendor_id' => $vendor->id]);
    $delivItem = DeliveryItem::factory()->create([
        'delivery_id' => $delivery->id,
        'po_item_id' => $poItem->id,
        'is_invoiced' => true,
    ]);

    $invoice = Invoice::factory()->create([
        'vendor_id' => $vendor->id,
        'purchase_order_id' => $po->id,
        'status' => InvoiceStatus::SUBMITTED,
    ]);

    InvoiceLine::factory()->create([
        'invoice_id' => $invoice->id,
        'delivery_item_id' => $delivItem->id,
    ]);

    $this->actingAs($spv);

    Livewire::test(InvoiceShow::class, ['invoice' => $invoice])
        ->set('reject_reason', 'Total nominal faktur salah perhitungan pajak.')
        ->call('rejectInvoice')
        ->assertHasNoErrors();

    $invoice->refresh();
    expect($invoice->isRejected())->toBeTrue()
        ->and($invoice->reject_reason)->toContain('Total nominal faktur salah')
        ->and($delivItem->fresh()->is_invoiced)->toBeFalse(); // Unlocked for vendor revision!
});

test('vendor a cannot access vendor b invoice', function () {
    $vendorA = Vendor::factory()->create();
    $vendorB = Vendor::factory()->create();

    $vendorUserA = User::factory()->vendor($vendorA->id)->create();
    $invoiceB = Invoice::factory()->create(['vendor_id' => $vendorB->id]);

    $this->actingAs($vendorUserA);

    $this->get(route('invoices.show', $invoiceB))
        ->assertNotFound();
});

test('invoice number is auto-filled from po number, editable, and allows multiple invoices to share the same po number', function () {
    $vendor = Vendor::factory()->create();
    $vendorUser = User::factory()->vendor($vendor->id)->create();

    $po = PurchaseOrder::factory()->create([
        'vendor_id' => $vendor->id,
        'po_number' => '47158801',
    ]);
    $poItem = PoItem::factory()->create(['purchase_order_id' => $po->id, 'qty_ordered' => 20, 'unit_price' => 5000]);

    $deliv1 = Delivery::factory()->confirmed()->create(['purchase_order_id' => $po->id, 'vendor_id' => $vendor->id]);
    $delivItem1 = DeliveryItem::factory()->create([
        'delivery_id' => $deliv1->id,
        'po_item_id' => $poItem->id,
        'qty_sent' => 10,
        'qty_received' => 10,
        'is_invoiced' => false,
    ]);

    $deliv2 = Delivery::factory()->confirmed()->create(['purchase_order_id' => $po->id, 'vendor_id' => $vendor->id]);
    $delivItem2 = DeliveryItem::factory()->create([
        'delivery_id' => $deliv2->id,
        'po_item_id' => $poItem->id,
        'qty_sent' => 10,
        'qty_received' => 10,
        'is_invoiced' => false,
    ]);

    $this->actingAs($vendorUser);

    // 1. First invoice auto-fills invoice_number with PO number and saves
    Livewire::test(InvoiceCreate::class)
        ->set('purchase_order_id', $po->id)
        ->assertSet('invoice_number', '47158801')
        ->set('selected_item_ids', [$delivItem1->id])
        ->call('save')
        ->assertHasNoErrors();

    // 2. Second invoice for the same PO also auto-fills with the same PO number and saves cleanly by unique id
    Livewire::test(InvoiceCreate::class, ['po_id' => $po->id])
        ->assertSet('invoice_number', '47158801')
        ->set('selected_item_ids', [$delivItem2->id])
        ->call('save')
        ->assertHasNoErrors();

    $invoices = Invoice::where('invoice_number', '47158801')->orderBy('id')->get();
    expect($invoices)->toHaveCount(2)
        ->and($invoices[0]->id)->not->toBe($invoices[1]->id);
});

test('spv cannot approve or pay invoice before linked deliveries are verified by tc', function () {
    $vendor = Vendor::factory()->create();
    $vendorUser = User::factory()->vendor($vendor->id)->create();
    $spv = User::factory()->spv()->create();

    $po = PurchaseOrder::factory()->create([
        'vendor_id' => $vendor->id,
        'po_number' => '47159001',
    ]);
    $poItem = PoItem::factory()->create(['purchase_order_id' => $po->id, 'qty_ordered' => 20, 'unit_price' => 5000]);

    // Delivery is still SUBMITTED (not yet confirmed by TC)
    $delivery = Delivery::factory()->create([
        'purchase_order_id' => $po->id,
        'vendor_id' => $vendor->id,
        'code' => '47159001',
        'status' => DeliveryStatus::SUBMITTED,
    ]);
    $delivItem = DeliveryItem::factory()->create([
        'delivery_id' => $delivery->id,
        'po_item_id' => $poItem->id,
        'qty_sent' => 10,
        'qty_received' => null,
        'is_invoiced' => false,
    ]);

    // Vendor creates invoice immediately after creating DO
    Livewire::actingAs($vendorUser)
        ->test(InvoiceCreate::class, ['po_id' => $po->id])
        ->set('selected_item_ids', [$delivItem->id])
        ->call('save')
        ->assertHasNoErrors();

    $invoice = Invoice::where('purchase_order_id', $po->id)->firstOrFail();

    // SPV cannot approve or pay while DO is still unconfirmed
    Livewire::actingAs($spv)
        ->test(InvoiceShow::class, ['invoice' => $invoice])
        ->assertSee('Menunggu Verifikasi Fisik Surat Jalan (DO) oleh Tim TC')
        ->call('approveInvoice')
        ->assertForbidden();

    Livewire::actingAs($spv)
        ->test(InvoiceShow::class, ['invoice' => $invoice])
        ->set('pay_amount', 50000)
        ->set('payment_date', '2026-11-30')
        ->call('recordPayment')
        ->assertForbidden();

    // Once TC confirms the DO, SPV can approve and pay the invoice
    $delivery->update(['status' => DeliveryStatus::CONFIRMED, 'confirmed_by' => $spv->id, 'confirmed_at' => now()]);
    $delivItem->update(['qty_received' => 10]);

    Livewire::actingAs($spv)
        ->test(InvoiceShow::class, ['invoice' => $invoice->fresh()])
        ->call('approveInvoice')
        ->assertHasNoErrors();

    expect($invoice->fresh()->isApproved())->toBeTrue();

    Livewire::actingAs($spv)
        ->test(InvoiceShow::class, ['invoice' => $invoice->fresh()])
        ->set('pay_amount', 50000)
        ->set('payment_date', '2026-11-30')
        ->call('recordPayment')
        ->assertHasNoErrors();

    expect($invoice->fresh()->isPaid())->toBeTrue();
});

test('invoice create renders searchable po dropdown with po number and search input', function () {
    $vendor = Vendor::factory()->create(['name' => 'CV Search Invoice']);
    $vendorUser = User::factory()->vendor($vendor->id)->create();

    $po = PurchaseOrder::factory()->create([
        'vendor_id' => $vendor->id,
        'po_number' => '47158899',
    ]);
    $poItem = PoItem::factory()->create(['purchase_order_id' => $po->id, 'qty_ordered' => 10, 'unit_price' => 5000]);
    $deliv = Delivery::factory()->confirmed()->create(['purchase_order_id' => $po->id, 'vendor_id' => $vendor->id]);
    DeliveryItem::factory()->create([
        'delivery_id' => $deliv->id,
        'po_item_id' => $poItem->id,
        'qty_sent' => 10,
        'qty_received' => 10,
        'is_invoiced' => false,
    ]);

    Livewire::actingAs($vendorUser)
        ->test(InvoiceCreate::class)
        ->assertSee('Ketik nomor PO atau nama vendor...')
        ->assertSee('47158899')
        ->assertSee('CV Search Invoice');
});

test('invoice create preselects po dropdown and eligible items when navigated via po_id query string', function () {
    $vendor = Vendor::factory()->create(['name' => 'CV Invoice Query AutoFill']);
    $vendorUser = User::factory()->vendor($vendor->id)->create();

    $po = PurchaseOrder::factory()->create([
        'vendor_id' => $vendor->id,
        'po_number' => '532167896',
        'status' => PoStatus::ACTIVE,
    ]);
    $poItem = PoItem::factory()->create([
        'purchase_order_id' => $po->id,
        'item_name' => 'Snack Box Query',
        'qty_ordered' => 10,
        'unit_price' => 15000,
    ]);
    $deliv = Delivery::factory()->create([
        'purchase_order_id' => $po->id,
        'vendor_id' => $vendor->id,
        'code' => '532167896',
        'status' => DeliveryStatus::SUBMITTED,
    ]);
    $delivItem = DeliveryItem::factory()->create([
        'delivery_id' => $deliv->id,
        'po_item_id' => $poItem->id,
        'qty_sent' => 10,
        'is_invoiced' => false,
    ]);

    Livewire::actingAs($vendorUser)
        ->withQueryParams(['po_id' => $po->id])
        ->test(InvoiceCreate::class)
        ->assertSet('purchase_order_id', $po->id)
        ->assertSet('invoice_number', '532167896')
        ->assertSet('selected_item_ids', [$delivItem->id])
        ->assertSee('Snack Box Query');
});
