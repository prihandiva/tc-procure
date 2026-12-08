<div class="space-y-6 max-w-7xl mx-auto w-full min-w-0">
    <!-- Breadcrumb & Back -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="flex items-center gap-3">
            <a href="{{ route('purchase-orders.index') }}" wire:navigate class="flex size-10 items-center justify-center text-slate-500 hover:text-slate-800 dark:text-zinc-400 dark:hover:text-zinc-100 bg-white dark:bg-zinc-900 rounded-xl border border-slate-200/80 dark:border-zinc-800 shadow-2xs hover:shadow-xs transition shrink-0">
                <flux:icon icon="arrow-left" class="size-4" />
            </a>
            <div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="text-2xl font-black tracking-tight text-slate-900 dark:text-white">
                        {{ $purchaseOrder->po_number }}
                    </h1>
                    <flux:badge size="sm" :color="$purchaseOrder->status->badgeColor()">
                        {{ $purchaseOrder->status->label() }}
                    </flux:badge>
                    @if ($purchaseOrder->type->value === 'non_po')
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-50 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300 border border-amber-200/60">
                            Non-PO
                        </span>
                    @else
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300 border border-indigo-200/60">
                            PO Resmi
                        </span>
                    @endif

                    @if ($purchaseOrder->is_delivery_completed)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-200/60">
                            <span class="size-1.5 rounded-full bg-emerald-500"></span>
                            Pengiriman Lengkap
                        </span>
                    @endif

                    @if ($purchaseOrder->is_paid_in_full)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950/80 dark:text-emerald-200 border border-emerald-300/60">
                            <span class="size-1.5 rounded-full bg-emerald-500"></span>
                            Lunas Penuh
                        </span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 dark:text-zinc-400 mt-1 flex flex-wrap items-center gap-2">
                    <span>Vendor: <strong class="text-slate-800 dark:text-zinc-200">{{ $purchaseOrder->vendor?->name ?? '-' }}</strong></span>
                    <span class="text-slate-300 dark:text-zinc-700">&bull;</span>
                    <span>Tgl PO: <strong class="text-slate-800 dark:text-zinc-200">{{ $purchaseOrder->po_date?->translatedFormat('d F Y') ?? '-' }}</strong></span>
                </p>
            </div>
        </div>

        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 w-full sm:w-auto">
            @if ($canEdit)
                <a href="{{ route('purchase-orders.edit', $purchaseOrder) }}" wire:navigate class="inline-flex items-center justify-center gap-1.5 px-4 py-2 text-xs font-bold text-amber-700 bg-amber-50 rounded-xl border border-amber-200 hover:bg-amber-100 dark:bg-amber-950/40 dark:border-amber-800/60 dark:text-amber-300 transition shadow-2xs">
                    <flux:icon icon="pencil-square" class="size-3.5" />
                    <span>Ubah PO</span>
                </a>
            @endif

            @if ($canComplete)
                <button type="button" wire:click="completePurchaseOrder" class="inline-flex items-center justify-center gap-1.5 px-4 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-500 rounded-xl shadow-xs transition cursor-pointer">
                    <flux:icon icon="check-circle" class="size-3.5" />
                    <span>Tandai Selesai</span>
                </button>
            @endif

            @if ($canCancel)
                <button type="button" wire:click="$set('showCancelModal', true)" class="inline-flex items-center justify-center gap-1.5 px-4 py-2 text-xs font-bold text-rose-700 bg-rose-50 rounded-xl border border-rose-200 hover:bg-rose-100 dark:bg-rose-950/40 dark:border-rose-800/60 dark:text-rose-300 transition shadow-2xs cursor-pointer">
                    <flux:icon icon="x-circle" class="size-3.5" />
                    <span>Batalkan PO</span>
                </button>
            @endif

            @if ($isVendor && $purchaseOrder->status->value === 'active' && $purchaseOrder->total_qty_remaining > 0)
                <a href="{{ route('deliveries.create', ['po_id' => $purchaseOrder->id]) }}" wire:navigate class="inline-flex items-center justify-center gap-1.5 px-4 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-500 rounded-xl shadow-xs transition transform active:scale-95">
                    <flux:icon icon="truck" class="size-3.5" />
                    <span>Kirim Makanan (Buat DO)</span>
                </a>
            @endif
        </div>
    </div>

    @if (session()->has('success'))
        <div class="flex items-center gap-3 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm dark:bg-emerald-950/40 dark:border-emerald-800/60 dark:text-emerald-300 shadow-2xs">
            <flux:icon.check-circle class="size-5 shrink-0 text-emerald-600" />
            <span class="font-medium">{{ session('success') }}</span>
        </div>
    @endif

    <!-- Metric Cards: Status Nominal & Keuangan (Executive 7 Metrics Grid) -->
    @php
        $orderedAmount = (int) $purchaseOrder->total_amount_ordered;
        $deliveredAmount = (int) $purchaseOrder->total_amount_delivered;
        $remainingAmount = (int) $purchaseOrder->total_amount_remaining;
        $deliveredPct = $orderedAmount > 0 ? min(100, round(($deliveredAmount / $orderedAmount) * 100, 1)) : 0;
        $remainingPct = $orderedAmount > 0 ? max(0, min(100, round(($remainingAmount / $orderedAmount) * 100, 1))) : 0;
    @endphp
    <div class="space-y-3">
        <!-- Row A: Ringkasan Nilai Kuota & Pemenuhan -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <!-- 1. Plafon Dipesan (Kontrak PO) -->
            <div class="rounded-2xl bg-white dark:bg-zinc-900 p-4 border border-slate-200/80 dark:border-zinc-800 shadow-xs">
                <div class="flex items-center justify-between text-[11px] font-bold text-slate-500 dark:text-zinc-400 uppercase tracking-wider">
                    <span>1. Plafon Dipesan</span>
                    <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 dark:bg-zinc-800 dark:text-zinc-300 text-[10px]">
                        {{ $purchaseOrder->poItems->count() }} Item
                    </span>
                </div>
                <div class="text-xl font-black text-slate-900 dark:text-white mt-2 truncate">
                    Rp {{ number_format($orderedAmount, 0, ',', '.') }}
                </div>
                <div class="mt-3 space-y-1">
                    <div class="h-1.5 w-full rounded-full bg-slate-100 dark:bg-zinc-800 overflow-hidden">
                        <div class="h-full bg-indigo-600 dark:bg-indigo-400 rounded-full" style="width: 100%"></div>
                    </div>
                    <div class="text-[10px] text-slate-400">Total nilai kontrak PO</div>
                </div>
            </div>

            <!-- 2. Diterima Fisik (Realisasi DO) -->
            <div class="rounded-2xl bg-white dark:bg-zinc-900 p-4 border border-emerald-200/80 dark:border-emerald-900/40 shadow-xs">
                <div class="flex items-center justify-between text-[11px] font-bold text-emerald-700 dark:text-emerald-400 uppercase tracking-wider">
                    <span>2. Diterima Fisik</span>
                    <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300 text-[10px]">
                        {{ $deliveredPct }}%
                    </span>
                </div>
                <div class="text-xl font-black text-emerald-600 dark:text-emerald-400 mt-2 truncate">
                    Rp {{ number_format($deliveredAmount, 0, ',', '.') }}
                </div>
                <div class="mt-3 space-y-1">
                    <div class="h-1.5 w-full rounded-full bg-emerald-100 dark:bg-emerald-950/40 overflow-hidden">
                        <div class="h-full bg-emerald-500 rounded-full transition-all duration-500" style="width: {{ $deliveredPct }}%"></div>
                    </div>
                    <div class="text-[10px] text-emerald-600/80 dark:text-emerald-400/80">Realisasi penerimaan DO terkonfirmasi</div>
                </div>
            </div>

            <!-- 3. Sisa Kuota Kirim -->
            <div class="rounded-2xl bg-white dark:bg-zinc-900 p-4 border border-amber-200/80 dark:border-amber-900/40 shadow-xs">
                <div class="flex items-center justify-between text-[11px] font-bold text-amber-700 dark:text-amber-400 uppercase tracking-wider">
                    <span>3. Sisa Kuota Kirim</span>
                    <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300 text-[10px]">
                        {{ $remainingPct }}%
                    </span>
                </div>
                <div class="text-xl font-black text-amber-600 dark:text-amber-400 mt-2 truncate">
                    Rp {{ number_format($remainingAmount, 0, ',', '.') }}
                </div>
                <div class="mt-3 space-y-1">
                    <div class="h-1.5 w-full rounded-full bg-amber-100 dark:bg-amber-950/40 overflow-hidden">
                        <div class="h-full bg-amber-500 rounded-full transition-all duration-500" style="width: {{ $remainingPct }}%"></div>
                    </div>
                    <div class="text-[10px] text-amber-600/80 dark:text-amber-400/80">Sisa plafon yang dapat dikirim</div>
                </div>
            </div>
        </div>

        <!-- Row B: Siklus Tagihan & Pembayaran -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <!-- 4. Sudah Ditagih -->
            <div class="rounded-2xl bg-white dark:bg-zinc-900 p-4 border border-slate-200/80 dark:border-zinc-800 shadow-xs">
                <div class="text-[11px] font-bold text-sky-700 dark:text-sky-400 uppercase tracking-wider">4. Total Ditagih</div>
                <div class="text-base font-extrabold text-sky-600 dark:text-sky-400 mt-2 truncate">
                    Rp {{ number_format($purchaseOrder->total_amount_invoiced, 0, ',', '.') }}
                </div>
                <div class="text-[10px] text-slate-400 mt-1">Dari invoice aktif</div>
            </div>

            <!-- 5. Belum Ditagih -->
            <div class="rounded-2xl bg-white dark:bg-zinc-900 p-4 border border-slate-200/80 dark:border-zinc-800 shadow-xs">
                <div class="text-[11px] font-bold text-slate-500 dark:text-zinc-400 uppercase tracking-wider">5. Siap Ditagih</div>
                <div class="text-base font-extrabold text-slate-800 dark:text-zinc-200 mt-2 truncate">
                    Rp {{ number_format($purchaseOrder->total_amount_uninvoiced, 0, ',', '.') }}
                </div>
                <div class="text-[10px] text-slate-400 mt-1">Terkirim blm difaktur</div>
            </div>

            <!-- 6. Sudah Dibayar -->
            <div class="rounded-2xl bg-white dark:bg-zinc-900 p-4 border border-emerald-200/80 dark:border-emerald-900/40 shadow-xs">
                <div class="text-[11px] font-bold text-emerald-700 dark:text-emerald-400 uppercase tracking-wider">6. Lunas SAP</div>
                <div class="text-base font-extrabold text-emerald-600 dark:text-emerald-400 mt-2 truncate">
                    Rp {{ number_format($purchaseOrder->total_amount_paid, 0, ',', '.') }}
                </div>
                <div class="text-[10px] text-slate-400 mt-1">Kasir / SAP posted</div>
            </div>

            <!-- 7. Belum Dibayar -->
            <div class="rounded-2xl bg-white dark:bg-zinc-900 p-4 border border-slate-200/80 dark:border-zinc-800 shadow-xs">
                <div class="text-[11px] font-bold text-rose-700 dark:text-rose-400 uppercase tracking-wider">7. Sisa Bayar</div>
                <div class="text-base font-extrabold text-rose-600 dark:text-rose-400 mt-2 truncate">
                    Rp {{ number_format($purchaseOrder->total_amount_unpaid, 0, ',', '.') }}
                </div>
                <div class="text-[10px] text-slate-400 mt-1">Tagihan dlm proses</div>
            </div>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="border-b border-slate-200 dark:border-zinc-800 flex items-center gap-2 overflow-x-auto whitespace-nowrap pb-0.5 w-full max-w-full">
        <button wire:click="$set('activeTab', 'items')" class="flex items-center gap-2 px-4 py-3 text-xs font-bold border-b-2 transition shrink-0 {{ $activeTab === 'items' ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-slate-500 hover:text-slate-800 dark:text-zinc-400 dark:hover:text-zinc-200' }}">
            <flux:icon icon="cube" class="size-4" />
            <span>Daftar Item PO</span>
            <span class="px-2 py-0.5 rounded-full text-[10px] bg-slate-100 dark:bg-zinc-800 text-slate-600 dark:text-zinc-300">
                {{ $purchaseOrder->poItems->count() }}
            </span>
        </button>
        <button wire:click="$set('activeTab', 'deliveries')" class="flex items-center gap-2 px-4 py-3 text-xs font-bold border-b-2 transition shrink-0 {{ $activeTab === 'deliveries' ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-slate-500 hover:text-slate-800 dark:text-zinc-400 dark:hover:text-zinc-200' }}">
            <flux:icon icon="truck" class="size-4" />
            <span>Riwayat Pengiriman (DO)</span>
            <span class="px-2 py-0.5 rounded-full text-[10px] bg-slate-100 dark:bg-zinc-800 text-slate-600 dark:text-zinc-300">
                {{ $purchaseOrder->deliveries->count() }}
            </span>
        </button>
        <button wire:click="$set('activeTab', 'invoices')" class="flex items-center gap-2 px-4 py-3 text-xs font-bold border-b-2 transition shrink-0 {{ $activeTab === 'invoices' ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-slate-500 hover:text-slate-800 dark:text-zinc-400 dark:hover:text-zinc-200' }}">
            <flux:icon icon="document-text" class="size-4" />
            <span>Riwayat Tagihan (Invoice)</span>
            <span class="px-2 py-0.5 rounded-full text-[10px] bg-slate-100 dark:bg-zinc-800 text-slate-600 dark:text-zinc-300">
                {{ $purchaseOrder->invoices->count() }}
            </span>
        </button>
        <button wire:click="$set('activeTab', 'documents')" class="flex items-center gap-2 px-4 py-3 text-xs font-bold border-b-2 transition shrink-0 {{ $activeTab === 'documents' ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-slate-500 hover:text-slate-800 dark:text-zinc-400 dark:hover:text-zinc-200' }}">
            <flux:icon icon="paper-clip" class="size-4" />
            <span>Dokumen Lampiran</span>
            <span class="px-2 py-0.5 rounded-full text-[10px] bg-slate-100 dark:bg-zinc-800 text-slate-600 dark:text-zinc-300">
                {{ $purchaseOrder->documents->count() }}
            </span>
        </button>
        @if ($canViewAudit)
            <button wire:click="$set('activeTab', 'audit')" class="flex items-center gap-2 px-4 py-3 text-xs font-bold border-b-2 transition shrink-0 {{ $activeTab === 'audit' ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-slate-500 hover:text-slate-800 dark:text-zinc-400 dark:hover:text-zinc-200' }}">
                <flux:icon icon="shield-check" class="size-4" />
                <span>Riwayat Aktivitas</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] bg-slate-100 dark:bg-zinc-800 text-slate-600 dark:text-zinc-300">
                    {{ $auditLogs->count() }}
                </span>
            </button>
        @endif
    </div>

    <!-- Tab 1: Item PO -->
    @if ($activeTab === 'items')
        <div class="rounded-2xl bg-white dark:bg-zinc-900 border border-slate-200/80 dark:border-zinc-800 shadow-xs overflow-hidden">
            <div class="w-full max-w-full overflow-x-auto">
                <table class="min-w-[640px] w-full text-left text-sm text-slate-700 dark:text-zinc-300 divide-y divide-slate-100 dark:divide-zinc-800 whitespace-nowrap">
                    <thead class="bg-slate-50/80 dark:bg-zinc-800/60 font-bold text-slate-500 dark:text-zinc-400 text-[11px] uppercase tracking-wider">
                        <tr>
                            <th class="px-6 py-3.5">Nama Item</th>
                            <th class="px-6 py-3.5 text-center">Satuan</th>
                            <th class="px-6 py-3.5 text-center">Dipesan</th>
                            <th class="px-6 py-3.5 text-center">Terkirim</th>
                            <th class="px-6 py-3.5 text-center">Sisa</th>
                            <th class="px-6 py-3.5 text-right">Harga Terkunci</th>
                            <th class="px-6 py-3.5 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-zinc-800">
                        @forelse ($purchaseOrder->poItems as $item)
                            <tr class="hover:bg-slate-50/60 dark:hover:bg-zinc-800/40 transition">
                                <td class="px-6 py-4 font-bold text-slate-900 dark:text-white">{{ $item->item_name }}</td>
                                <td class="px-6 py-4 text-center font-mono text-xs text-slate-500">{{ $item->unit }}</td>
                                <td class="px-6 py-4 text-center font-semibold text-slate-800 dark:text-zinc-200">{{ number_format($item->qty_ordered, 2, ',', '.') }}</td>
                                <td class="px-6 py-4 text-center text-emerald-600 dark:text-emerald-400 font-bold">{{ number_format($item->qty_delivered, 2, ',', '.') }}</td>
                                <td class="px-6 py-4 text-center text-amber-600 dark:text-amber-400 font-semibold">{{ number_format($item->qty_remaining, 2, ',', '.') }}</td>
                                <td class="px-6 py-4 text-right text-slate-600 dark:text-zinc-400">Rp {{ number_format($item->unit_price, 0, ',', '.') }}</td>
                                <td class="px-6 py-4 text-right font-bold text-slate-900 dark:text-white">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-8 text-center text-xs text-slate-400">
                                    Belum ada item barang/jasa pada PO ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot class="bg-slate-50/80 dark:bg-zinc-800/60 font-bold">
                        <tr>
                            <td colspan="6" class="px-6 py-4 text-right text-xs uppercase tracking-wider text-slate-500">TOTAL NILAI PLAFON PO:</td>
                            <td class="px-6 py-4 text-right text-lg font-black text-indigo-600 dark:text-indigo-400">
                                Rp {{ number_format($purchaseOrder->total_amount, 0, ',', '.') }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    @endif

    <!-- Tab 2: Pengiriman / DO -->
    @if ($activeTab === 'deliveries')
        <div class="rounded-2xl bg-white dark:bg-zinc-900 border border-slate-200/80 dark:border-zinc-800 shadow-xs overflow-hidden">
            @if ($purchaseOrder->deliveries->isEmpty())
                <div class="text-center py-12 text-slate-400 text-sm">
                    Belum ada riwayat pengiriman untuk PO ini.
                </div>
            @else
                <div class="w-full max-w-full overflow-x-auto">
                    <table class="min-w-[640px] w-full text-left text-sm text-slate-700 dark:text-zinc-300 divide-y divide-slate-100 dark:divide-zinc-800 whitespace-nowrap">
                        <thead class="bg-slate-50/80 dark:bg-zinc-800/60 font-bold text-slate-500 dark:text-zinc-400 text-[11px] uppercase tracking-wider">
                            <tr>
                                <th class="px-6 py-3.5">Kode Pengiriman</th>
                                <th class="px-6 py-3.5">Tanggal</th>
                                <th class="px-6 py-3.5">No. DO Vendor</th>
                                <th class="px-6 py-3.5 text-center">Status</th>
                                <th class="px-6 py-3.5">Rincian Item</th>
                                <th class="px-6 py-3.5 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-zinc-800">
                            @foreach ($purchaseOrder->deliveries as $deliv)
                                <tr class="hover:bg-slate-50/60 dark:hover:bg-zinc-800/40 transition">
                                    <td class="px-6 py-4 font-bold text-slate-900 dark:text-white">{{ $deliv->code }}</td>
                                    <td class="px-6 py-4 text-xs text-slate-500">{{ $deliv->delivery_date?->format('d M Y') ?? '-' }}</td>
                                    <td class="px-6 py-4 text-xs font-mono">{{ $deliv->vendor_do_number ?: '-' }}</td>
                                    <td class="px-6 py-4 text-center">
                                        <flux:badge size="sm" :color="$deliv->status->color()">
                                            {{ $deliv->status->label() }}
                                        </flux:badge>
                                    </td>
                                    <td class="px-6 py-4 text-xs text-slate-500">{{ $deliv->deliveryItems->count() }} item barang</td>
                                    <td class="px-6 py-4 text-center">
                                        <a href="{{ route('deliveries.show', $deliv) }}" wire:navigate class="px-3 py-1.5 rounded-lg text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 dark:bg-zinc-800 dark:text-zinc-300 transition">
                                            Detail DO
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif

    <!-- Tab 3: Tagihan / Invoice -->
    @if ($activeTab === 'invoices')
        <div class="rounded-2xl bg-white dark:bg-zinc-900 border border-slate-200/80 dark:border-zinc-800 shadow-xs overflow-hidden">
            @if ($purchaseOrder->invoices->isEmpty())
                <div class="text-center py-12 text-slate-400 text-sm">
                    Belum ada tagihan/invoice yang diajukan untuk PO ini.
                </div>
            @else
                <div class="w-full max-w-full overflow-x-auto">
                    <table class="min-w-[640px] w-full text-left text-sm text-slate-700 dark:text-zinc-300 divide-y divide-slate-100 dark:divide-zinc-800 whitespace-nowrap">
                        <thead class="bg-slate-50/80 dark:bg-zinc-800/60 font-bold text-slate-500 dark:text-zinc-400 text-[11px] uppercase tracking-wider">
                            <tr>
                                <th class="px-6 py-3.5">Nomor Invoice</th>
                                <th class="px-6 py-3.5">Tanggal</th>
                                <th class="px-6 py-3.5 text-right">Nilai Tagihan</th>
                                <th class="px-6 py-3.5 text-center">Status</th>
                                <th class="px-6 py-3.5 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-zinc-800">
                            @foreach ($purchaseOrder->invoices as $inv)
                                <tr class="hover:bg-slate-50/60 dark:hover:bg-zinc-800/40 transition">
                                    <td class="px-6 py-4 font-bold text-slate-900 dark:text-white">{{ $inv->invoice_number }}</td>
                                    <td class="px-6 py-4 text-xs text-slate-500">{{ $inv->invoice_date?->format('d M Y') ?? '-' }}</td>
                                    <td class="px-6 py-4 text-right font-bold text-slate-900 dark:text-white">Rp {{ number_format($inv->total_amount, 0, ',', '.') }}</td>
                                    <td class="px-6 py-4 text-center">
                                        <flux:badge size="sm" :color="$inv->status->badgeColor()">
                                            {{ $inv->status->label() }}
                                        </flux:badge>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <a href="{{ route('invoices.show', $inv) }}" wire:navigate class="px-3 py-1.5 rounded-lg text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 dark:bg-zinc-800 dark:text-zinc-300 transition">
                                            Detail Invoice
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif

    <!-- Tab 4: Dokumen Lampiran -->
    @if ($activeTab === 'documents')
        <div class="space-y-6">
            @if ($canEdit)
                <!-- Form Upload Tambahan Dokumen -->
                <div class="rounded-2xl bg-white dark:bg-zinc-900 p-6 border border-slate-200/80 dark:border-zinc-800 shadow-xs space-y-4">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Unggah Berkas Lampiran PO Baru</h3>
                    <form wire:submit="uploadDocument" class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">Jenis Dokumen</label>
                                <select wire:model="document_type" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white">
                                    <option value="po">Dokumen PO Resmi</option>
                                    <option value="other">Lampiran Tambahan</option>
                                </select>
                                @error('document_type') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div class="sm:col-span-2">
                                <x-file-upload-camera
                                    model="new_document"
                                    :file="$new_document"
                                    label="Pilih Berkas / Foto Dokumen"
                                    help="Foto langsung dokumen PO atau unggah file PDF/JPG dari galeri."
                                />
                            </div>
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" class="w-full sm:w-auto px-5 py-2.5 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-500 rounded-xl shadow-xs transition" wire:loading.attr="disabled">
                                <span wire:loading.remove wire:target="uploadDocument">Unggah Dokumen</span>
                                <span wire:loading wire:target="uploadDocument">Mengunggah...</span>
                            </button>
                        </div>
                    </form>
                </div>
            @endif

            <!-- List of Documents -->
            <div class="rounded-2xl bg-white dark:bg-zinc-900 border border-slate-200/80 dark:border-zinc-800 shadow-xs p-5 space-y-3">
                <div class="font-bold text-xs uppercase tracking-wider text-slate-500 border-b border-slate-100 dark:border-zinc-800 pb-2.5">
                    Berkas Terlampir (Tersimpan Aman di Storage)
                </div>
                <x-document-preview-card :documents="$purchaseOrder->documents" />
            </div>
        </div>
    @endif

    {{-- Tab 5: Audit Timeline (SPV & Superadmin) --}}
    @if ($activeTab === 'audit' && $canViewAudit)
        <div class="rounded-2xl bg-white dark:bg-zinc-900 border border-slate-200/80 dark:border-zinc-800 shadow-xs p-5 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-zinc-800 pb-3">
                <div>
                    <div class="font-bold text-xs uppercase tracking-wider text-slate-500">Jejak Audit PO, Pengiriman (DO) & Invoice</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">Menampilkan hingga 25 aktivitas terbaru terkait pengadaan ini.</div>
                </div>
            </div>

            <div class="space-y-3">
                @forelse ($auditLogs as $log)
                    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2 p-3.5 rounded-xl bg-slate-50/70 dark:bg-zinc-800/40 border border-slate-100 dark:border-zinc-800">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wider bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300">
                                    {{ str_replace('_', ' ', $log->action) }}
                                </span>
                                <span class="text-xs font-semibold text-slate-800 dark:text-zinc-200">
                                    {{ class_basename((string) $log->auditable_type) }} #{{ $log->auditable_id }}
                                </span>
                                <span class="text-xs text-slate-500 dark:text-zinc-400">
                                    oleh <span class="font-semibold text-slate-700 dark:text-zinc-300">{{ $log->user->name ?? 'Sistem' }}</span>
                                </span>
                            </div>
                            @if (! empty($log->new_values))
                                <div class="text-[11px] font-mono text-slate-500 dark:text-zinc-400 break-all">
                                    {{ json_encode($log->new_values, JSON_UNESCAPED_UNICODE) }}
                                </div>
                            @endif
                        </div>
                        <div class="text-[11px] font-mono text-slate-400 shrink-0">
                            {{ $log->created_at?->format('d M Y H:i') }}
                        </div>
                    </div>
                @empty
                    <div class="text-center py-8 text-xs text-slate-400">
                        Belum ada catatan aktivitas audit untuk Purchase Order ini.
                    </div>
                @endforelse
            </div>
        </div>
    @endif

    @if ($showCancelModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm">
            <div class="bg-white dark:bg-zinc-900 rounded-2xl shadow-2xl border border-slate-200 dark:border-zinc-800 w-full max-w-md p-6 space-y-4">
                <div class="flex items-center gap-3 text-rose-600">
                    <div class="flex size-10 items-center justify-center rounded-xl bg-rose-50 dark:bg-rose-950/60">
                        <flux:icon icon="exclamation-triangle" class="size-5" />
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">
                            Batalkan PO {{ $purchaseOrder->po_number }}
                        </h3>
                        <p class="text-xs text-slate-400">PO yang dibatalkan tidak dapat menerima pengiriman baru</p>
                    </div>
                </div>

                <form wire:submit="cancelPurchaseOrder" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-zinc-300 mb-1.5">Alasan Pembatalan *</label>
                        <textarea wire:model="cancel_reason" rows="3" placeholder="contoh: Pelatihan dibatalkan / revisi pengadaan..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white focus:ring-2 focus:ring-rose-500 focus:outline-hidden"></textarea>
                        @error('cancel_reason') <span class="text-xs text-rose-600 mt-1 block font-medium">{{ $message }}</span> @enderror
                    </div>

                    <div class="flex justify-end gap-2.5 pt-2 border-t border-slate-100 dark:border-zinc-800">
                        <button type="button" wire:click="$set('showCancelModal', false)" class="px-4 py-2 text-xs font-semibold text-slate-600 bg-slate-100 rounded-xl hover:bg-slate-200 transition dark:bg-zinc-800 dark:text-zinc-300 cursor-pointer">
                            Tutup
                        </button>
                        <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-rose-600 hover:bg-rose-500 rounded-xl shadow-xs transition cursor-pointer">
                            Konfirmasi Batal PO
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
