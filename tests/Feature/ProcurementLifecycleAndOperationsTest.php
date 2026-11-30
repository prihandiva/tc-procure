<?php

use App\Enums\DeliveryStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PoStatus;
use App\Livewire\AuditLogs\Index as AuditLogsIndex;
use App\Livewire\Deliveries\Show as DeliveryShow;
use App\Livewire\Invoices\Show as InvoiceShow;
use App\Livewire\PurchaseOrders\Show as PurchaseOrderShow;
use App\Livewire\Reports\Index as ReportsIndex;
use App\Models\AuditLog;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\PoItem;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\Vendor;
use App\Notifications\TransactionActivityNotification;
use App\Services\ProcurementQueueService;
use App\Services\VendorBalanceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('purchase order automatically transitions to completed when fully delivered and paid in full', function () {
    $vendor = Vendor::factory()->create();
    $spv = User::factory()->spv()->create();

    $po = PurchaseOrder::factory()->create([
        'vendor_id' => $vendor->id,
        'po_number' => 'PO-COMPLETE-01',
        'status' => PoStatus::ACTIVE,
    ]);
    $poItem = PoItem::factory()->create([
        'purchase_order_id' => $po->id,
        'qty_ordered' => 10,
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
        'qty_sent' => 10,
        'qty_received' => null,
        'is_invoiced' => true,
    ]);

    $invoice = Invoice::factory()->create([
        'vendor_id' => $vendor->id,
        'purchase_order_id' => $po->id,
        'invoice_number' => 'PO-COMPLETE-01',
        'total_amount' => 100000,
        'status' => InvoiceStatus::SUBMITTED,
    ]);
    InvoiceLine::factory()->create([
        'invoice_id' => $invoice->id,
        'delivery_item_id' => $delivItem->id,
        'qty' => 10,
        'unit_price' => 10000,
        'amount' => 100000,
    ]);

    // 1. SPV confirms DO (PO still active because invoice is not paid yet)
    Livewire::actingAs($spv)
        ->test(DeliveryShow::class, ['delivery' => $delivery])
        ->set("receivedQuantities.{$delivItem->id}", 10)
        ->call('confirmDelivery')
        ->assertHasNoErrors();

    expect($po->fresh()->status)->toBe(PoStatus::ACTIVE);

    // 2. SPV pays invoice with SAP reference -> PO automatically marks COMPLETED
    Notification::fake();

    Livewire::actingAs($spv)
        ->test(InvoiceShow::class, ['invoice' => $invoice->fresh()])
        ->set('pay_amount', 100000)
        ->set('payment_date', '2026-11-30')
        ->set('payment_reference', '5000012345')
        ->set('payment_notes', 'Lunas via SAP')
        ->call('recordPayment')
        ->assertHasNoErrors();

    expect($po->fresh()->status)->toBe(PoStatus::COMPLETED)
        ->and($invoice->fresh()->payments()->first()?->reference_number)->toBe('5000012345');

    Livewire::actingAs($spv)
        ->test(InvoiceShow::class, ['invoice' => $invoice->fresh()])
        ->assertSee('5000012345');
});

test('spv can cancel active purchase order without confirmed deliveries while vendor cannot', function () {
    $vendor = Vendor::factory()->create();
    $vendorUser = User::factory()->vendor($vendor->id)->create();
    $spv = User::factory()->spv()->create();

    $po = PurchaseOrder::factory()->create([
        'vendor_id' => $vendor->id,
        'po_number' => 'PO-CANCEL-01',
        'status' => PoStatus::ACTIVE,
    ]);

    Livewire::actingAs($vendorUser)
        ->test(PurchaseOrderShow::class, ['purchaseOrder' => $po])
        ->set('cancel_reason', 'Vendor mencoba batal')
        ->call('cancelPurchaseOrder')
        ->assertForbidden();

    Livewire::actingAs($spv)
        ->test(PurchaseOrderShow::class, ['purchaseOrder' => $po])
        ->set('cancel_reason', 'Kegiatan pelatihan ditunda ke tahun depan')
        ->call('cancelPurchaseOrder')
        ->assertHasNoErrors();

    expect($po->fresh()->status)->toBe(PoStatus::CANCELLED)
        ->and($po->fresh()->notes)->toContain('Kegiatan pelatihan ditunda');
});

test('deliveries report preview and export work cleanly with pagination and isFullyInvoiced', function () {
    $spv = User::factory()->spv()->create();
    $vendor = Vendor::factory()->create(['name' => 'CV Report Test']);
    $po = PurchaseOrder::factory()->create([
        'vendor_id' => $vendor->id,
        'po_number' => 'PO-REP-DELIV',
        'status' => PoStatus::ACTIVE,
    ]);
    $poItem = PoItem::factory()->create([
        'purchase_order_id' => $po->id,
        'qty_ordered' => 200,
        'unit_price' => 5000,
    ]);

    for ($i = 1; $i <= 16; $i++) {
        $deliv = Delivery::factory()->confirmed()->create([
            'purchase_order_id' => $po->id,
            'vendor_id' => $vendor->id,
            'code' => sprintf('PO-REP-DELIV-%02d', $i),
            'delivery_date' => now()->format('Y-m-d'),
        ]);
        DeliveryItem::factory()->create([
            'delivery_id' => $deliv->id,
            'po_item_id' => $poItem->id,
            'qty_sent' => 5,
            'qty_received' => 5,
            'is_invoiced' => $i === 16,
        ]);
    }

    Livewire::actingAs($spv)
        ->test(ReportsIndex::class, ['reportType' => 'deliveries'])
        ->assertSee('16 Baris Data')
        ->assertSee('Sudah Ditagih')
        ->assertSee('Belum Ditagih')
        ->assertSee('PO-REP-DELIV-16')
        ->assertDontSee('PO-REP-DELIV-01');

    $excelResponse = $this->actingAs($spv)->post(route('reports.export'), [
        'report_type' => 'deliveries',
        'format' => 'excel',
    ]);
    $excelResponse->assertOk();

    $pdfResponse = $this->actingAs($spv)->post(route('reports.export'), [
        'report_type' => 'deliveries',
        'format' => 'pdf',
    ]);
    $pdfResponse->assertOk();
});

test('vendor balance service summarizes active vendors accurately', function () {
    $vendor = Vendor::factory()->create(['name' => 'CV Saldo Akurat']);
    $po = PurchaseOrder::factory()->create([
        'vendor_id' => $vendor->id,
        'status' => PoStatus::ACTIVE,
    ]);
    $poItem = PoItem::factory()->create([
        'purchase_order_id' => $po->id,
        'qty_ordered' => 10,
        'unit_price' => 20000,
    ]);
    $delivery = Delivery::factory()->confirmed()->create([
        'purchase_order_id' => $po->id,
        'vendor_id' => $vendor->id,
    ]);
    DeliveryItem::factory()->create([
        'delivery_id' => $delivery->id,
        'po_item_id' => $poItem->id,
        'qty_sent' => 4,
        'qty_received' => 4,
    ]);

    Invoice::factory()->create([
        'vendor_id' => $vendor->id,
        'purchase_order_id' => $po->id,
        'total_amount' => 80000,
        'paid_amount' => 30000,
        'status' => InvoiceStatus::IN_PAYMENT,
    ]);

    $summary = app(VendorBalanceService::class)->summarize($vendor->id)->first();

    expect($summary)->not->toBeNull()
        ->and($summary['po_value'])->toBe(200000)
        ->and($summary['delivered_value'])->toBe(80000)
        ->and($summary['remaining_value'])->toBe(120000)
        ->and($summary['invoiced_value'])->toBe(80000)
        ->and($summary['paid_value'])->toBe(30000)
        ->and($summary['unpaid_value'])->toBe(50000);
});

test('transaction notification is queueable and reminder command notifies spv for overdue invoices and stale deliveries', function () {
    expect(TransactionActivityNotification::class)
        ->toImplement(ShouldQueue::class);

    Notification::fake();

    $spv = User::factory()->spv()->create(['email' => 'spv-reminder@tcprocure.test']);
    $vendor = Vendor::factory()->create();
    $po = PurchaseOrder::factory()->create(['vendor_id' => $vendor->id]);

    // Overdue invoice (> 14 days old, unpaid)
    Invoice::factory()->create([
        'vendor_id' => $vendor->id,
        'purchase_order_id' => $po->id,
        'invoice_number' => 'INV-OVERDUE-99',
        'invoice_date' => now()->subDays(20)->toDateString(),
        'status' => InvoiceStatus::APPROVED,
    ]);

    // Stale unconfirmed delivery (> 1 day old)
    Delivery::factory()->create([
        'vendor_id' => $vendor->id,
        'purchase_order_id' => $po->id,
        'code' => 'DO-STALE-99',
        'delivery_date' => now()->subDays(3)->toDateString(),
        'status' => DeliveryStatus::SUBMITTED,
    ]);

    // Dry run does not send notifications
    $this->artisan('tcprocure:send-reminders --dry-run')
        ->assertSuccessful();
    Notification::assertNothingSent();

    // Actual run sends daily reminder to SPV
    $this->artisan('tcprocure:send-reminders')
        ->assertSuccessful();

    Notification::assertSentTo(
        $spv,
        TransactionActivityNotification::class,
        fn (TransactionActivityNotification $n) => $n->eventType === 'procurement.daily_reminder'
    );
});

test('audit logs page is accessible only by superadmin and displays audit entries', function () {
    $superadmin = User::factory()->superadmin()->create();
    $spv = User::factory()->spv()->create();
    $vendor = Vendor::factory()->create(['name' => 'CV Audit Target']);
    $vendorUser = User::factory()->vendor($vendor->id)->create();

    AuditLog::log('created', $vendor, ['name' => 'CV Audit Target'], null, $superadmin->id);

    $this->actingAs($spv)->get(route('audit-logs.index'))->assertForbidden();
    $this->actingAs($vendorUser)->get(route('audit-logs.index'))->assertForbidden();

    $this->actingAs($superadmin)
        ->get(route('audit-logs.index'))
        ->assertOk()
        ->assertSee('Riwayat Audit Sistem')
        ->assertSee('CV Audit Target');

    Livewire::actingAs($superadmin)
        ->test(AuditLogsIndex::class)
        ->set('entity', 'Vendor')
        ->assertSee('CV Audit Target');
});

test('purchase order detail shows inline audit timeline to spv and superadmin but hides it from vendor', function () {
    $vendor = Vendor::factory()->create();
    $vendorUser = User::factory()->vendor($vendor->id)->create();
    $spv = User::factory()->spv()->create();

    $po = PurchaseOrder::factory()->create([
        'vendor_id' => $vendor->id,
        'po_number' => 'PO-AUDIT-TIMELINE-01',
        'status' => PoStatus::ACTIVE,
    ]);

    AuditLog::log('created', $po, ['po_number' => $po->po_number], null, $spv->id);

    Livewire::actingAs($vendorUser)
        ->test(PurchaseOrderShow::class, ['purchaseOrder' => $po])
        ->assertDontSee('Riwayat Aktivitas');

    Livewire::actingAs($spv)
        ->test(PurchaseOrderShow::class, ['purchaseOrder' => $po])
        ->assertSee('Riwayat Aktivitas')
        ->set('activeTab', 'audit')
        ->assertSee('PO-AUDIT-TIMELINE-01');
});

test('procurement queue service filters active purchase orders with remaining delivery quota in sql', function () {
    $vendor = Vendor::factory()->create();
    $vendorUser = User::factory()->vendor($vendor->id)->create();
    $spv = User::factory()->spv()->create();

    $openPo = PurchaseOrder::factory()->create([
        'vendor_id' => $vendor->id,
        'po_number' => 'PO-OPEN-QUOTA',
        'status' => PoStatus::ACTIVE,
    ]);
    PoItem::factory()->create([
        'purchase_order_id' => $openPo->id,
        'qty_ordered' => 10,
        'unit_price' => 5000,
    ]);

    $fulfilledPo = PurchaseOrder::factory()->create([
        'vendor_id' => $vendor->id,
        'po_number' => 'PO-FULL-QUOTA',
        'status' => PoStatus::ACTIVE,
    ]);
    $fulfilledItem = PoItem::factory()->create([
        'purchase_order_id' => $fulfilledPo->id,
        'qty_ordered' => 5,
        'unit_price' => 5000,
    ]);
    $delivery = Delivery::factory()->create([
        'purchase_order_id' => $fulfilledPo->id,
        'vendor_id' => $vendor->id,
        'status' => DeliveryStatus::CONFIRMED,
    ]);
    DeliveryItem::factory()->create([
        'delivery_id' => $delivery->id,
        'po_item_id' => $fulfilledItem->id,
        'qty_sent' => 5,
        'qty_received' => 5,
    ]);

    $service = app(ProcurementQueueService::class);
    $vendorQueue = $service->readyForDeliveryPos($vendorUser);
    $spvCounts = $service->headerCounts($spv);

    expect($vendorQueue->pluck('id')->all())->toBe([$openPo->id])
        ->and($spvCounts['incoming_pos'])->toBe(1);
});
