<?php

use App\Enums\DeliveryStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PoStatus;
use App\Livewire\Deliveries\Show as DeliveryShow;
use App\Livewire\Help\Index as HelpIndex;
use App\Livewire\Invoices\Show as InvoiceShow;
use App\Livewire\Items\Index as ItemsIndex;
use App\Livewire\PurchaseOrders\Create as PurchaseOrderCreate;
use App\Livewire\Reports\Index as ReportsIndex;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Invoice;
use App\Models\Item;
use App\Models\PoItem;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\Vendor;
use Livewire\Livewire;

test('vendor user without assigned vendor_id fails closed and sees zero scoped transactions', function () {
    $vendor = Vendor::factory()->create();
    PurchaseOrder::factory()->create(['vendor_id' => $vendor->id, 'po_number' => 'PO-SECRET-001']);

    $orphanVendorUser = User::factory()->vendor(null)->create();

    $this->actingAs($orphanVendorUser);

    expect(PurchaseOrder::count())->toBe(0)
        ->and(Delivery::count())->toBe(0)
        ->and(Invoice::count())->toBe(0);
});

test('reports page handles malformed url dates and invalid report types without crashing', function () {
    $spv = User::factory()->spv()->create();

    Livewire::actingAs($spv)
        ->withQueryParams([
            'reportType' => 'unknown_type',
            'date_from' => 'not-a-date',
            'date_to' => 'invalid-date',
        ])
        ->test(ReportsIndex::class)
        ->assertSet('reportType', 'po')
        ->assertOk();
});

test('master item preserves zero default_price instead of converting it to null', function () {
    $superAdmin = User::factory()->superadmin()->create();

    Livewire::actingAs($superAdmin)
        ->test(ItemsIndex::class)
        ->set('name', 'Item Gratis Uji')
        ->set('unit', 'pc')
        ->set('itemType', 'goods')
        ->set('default_price', 0)
        ->set('is_active', true)
        ->call('save')
        ->assertHasNoErrors();

    $item = Item::where('name', 'Item Gratis Uji')->first();

    expect($item)->not->toBeNull()
        ->and($item->default_price)->toBe(0);
});

test('delivery confirmation shows inline validation message when received quantity exceeds remaining quota', function () {
    $vendor = Vendor::factory()->create();
    $spv = User::factory()->spv()->create();
    $po = PurchaseOrder::factory()->create(['vendor_id' => $vendor->id, 'status' => PoStatus::ACTIVE]);
    $poItem = PoItem::factory()->create(['purchase_order_id' => $po->id, 'item_name' => 'Snack Box', 'qty_ordered' => 10]);

    $delivery = Delivery::factory()->create([
        'purchase_order_id' => $po->id,
        'vendor_id' => $vendor->id,
        'status' => DeliveryStatus::SUBMITTED,
    ]);
    $delivItem = DeliveryItem::factory()->create([
        'delivery_id' => $delivery->id,
        'po_item_id' => $poItem->id,
        'qty_sent' => 10,
    ]);

    Livewire::actingAs($spv)
        ->test(DeliveryShow::class, ['delivery' => $delivery])
        ->set("receivedQuantities.{$delivItem->id}", 15)
        ->call('confirmDelivery')
        ->assertHasErrors(["receivedQuantities.{$delivItem->id}"])
        ->assertSee('melebihi sisa kuota PO');
});

test('purchase order creation trims po_number before validation and rejects soft-deleted vendors', function () {
    $spv = User::factory()->spv()->create();
    $vendor = Vendor::factory()->create();
    PurchaseOrder::factory()->create(['vendor_id' => $vendor->id, 'po_number' => 'PO-TRIM-001']);

    $deletedVendor = Vendor::factory()->create();
    $deletedVendor->delete();

    Livewire::actingAs($spv)
        ->test(PurchaseOrderCreate::class)
        ->set('po_number', '  PO-TRIM-001  ')
        ->set('vendor_id', $deletedVendor->id)
        ->set('po_date', '2026-12-01')
        ->set('items', [[
            'item_id' => null,
            'item_name' => 'Snack',
            'unit' => 'pc',
            'qty_ordered' => 10,
            'unit_price' => 5000,
        ]])
        ->call('save')
        ->assertHasErrors(['po_number', 'vendor_id']);
});

test('vendor cannot call payFullAmount on invoice show', function () {
    $vendor = Vendor::factory()->create();
    $vendorUser = User::factory()->vendor($vendor->id)->create();
    $po = PurchaseOrder::factory()->create(['vendor_id' => $vendor->id]);
    $invoice = Invoice::factory()->create([
        'vendor_id' => $vendor->id,
        'purchase_order_id' => $po->id,
        'status' => InvoiceStatus::APPROVED,
        'total_amount' => 100000,
    ]);

    Livewire::actingAs($vendorUser)
        ->test(InvoiceShow::class, ['invoice' => $invoice])
        ->call('payFullAmount')
        ->assertForbidden();
});

test('vendor policy blocks deleting vendors that already have transaction history', function () {
    $superAdmin = User::factory()->superadmin()->create();
    $cleanVendor = Vendor::factory()->create();
    $usedVendor = Vendor::factory()->create();
    PurchaseOrder::factory()->create(['vendor_id' => $usedVendor->id]);

    expect($superAdmin->can('delete', $cleanVendor))->toBeTrue()
        ->and($superAdmin->can('delete', $usedVendor))->toBeFalse();
});

test('report export rejects disabled postings type and reports index warns on invalid date range', function () {
    $spv = User::factory()->spv()->create();

    $this->actingAs($spv)
        ->post(route('reports.export'), [
            'report_type' => 'postings',
            'format' => 'excel',
        ])
        ->assertSessionHasErrors('report_type');

    Livewire::actingAs($spv)
        ->test(ReportsIndex::class)
        ->set('date_from', '2026-12-10')
        ->set('date_to', '2026-12-01')
        ->assertSee('Rentang tanggal tidak valid');
});

test('help page ignores invalid tab names', function () {
    $spv = User::factory()->spv()->create();

    Livewire::actingAs($spv)
        ->test(HelpIndex::class)
        ->call('setTab', 'invalid-tab')
        ->assertSet('tab', 'flow');
});
