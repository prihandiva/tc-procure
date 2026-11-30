@props([
    'quickSearch' => '',
    'quickJump' => ['pos' => collect(), 'deliveries' => collect(), 'invoices' => collect()],
])

@php
    $hasTerm = trim((string) $quickSearch) !== '';
    $pos = $quickJump['pos'] ?? collect();
    $deliveries = $quickJump['deliveries'] ?? collect();
    $invoices = $quickJump['invoices'] ?? collect();
    $hasAnyResult = $pos->isNotEmpty() || $deliveries->isNotEmpty() || $invoices->isNotEmpty();
@endphp

<div class="rounded-2xl bg-white dark:bg-zinc-900 border border-slate-200/80 dark:border-zinc-800 p-4 shadow-xs space-y-3">
    <div class="flex flex-col sm:flex-row sm:items-center gap-3">
        <div class="flex items-center gap-2 shrink-0">
            <div class="flex size-8 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 dark:bg-indigo-950/60 dark:text-indigo-400">
                <flux:icon icon="bolt" class="size-4" />
            </div>
            <div>
                <div class="text-xs font-bold text-slate-900 dark:text-white">Lompat Cepat Dokumen</div>
                <div class="text-[11px] text-slate-400">Cari nomor PO, DO, Invoice, atau `#ID`</div>
            </div>
        </div>

        <div class="relative flex-1">
            <flux:icon icon="magnifying-glass" class="size-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
                type="text"
                wire:model.live.debounce.250ms="quickSearch"
                placeholder="Ketik nomor PO, no. surat jalan, nomor invoice, atau #12..."
                class="w-full pl-10 pr-9 py-2 text-xs rounded-xl border border-slate-200 dark:border-zinc-700 bg-slate-50/70 dark:bg-zinc-800/70 text-slate-900 dark:text-white focus:outline-hidden focus:ring-2 focus:ring-indigo-500"
            />
            @if ($hasTerm)
                <button
                    type="button"
                    wire:click="$set('quickSearch', '')"
                    class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 dark:hover:text-zinc-200 cursor-pointer"
                    title="Bersihkan pencarian"
                >
                    <flux:icon icon="x-mark" class="size-4" />
                </button>
            @endif
        </div>
    </div>

    @if ($hasTerm)
        @if ($hasAnyResult)
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 pt-2 border-t border-slate-100 dark:border-zinc-800">
                {{-- PO Matches --}}
                <div class="space-y-1.5">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Purchase Order ({{ $pos->count() }})</div>
                    @forelse ($pos as $po)
                        <a href="{{ route('purchase-orders.show', $po) }}" wire:navigate class="flex items-center justify-between gap-2 p-2 rounded-xl bg-slate-50 hover:bg-indigo-50/70 dark:bg-zinc-800/50 dark:hover:bg-indigo-950/40 border border-slate-200/60 dark:border-zinc-700/60 transition">
                            <div class="min-w-0">
                                <div class="text-xs font-bold text-slate-900 dark:text-white truncate">{{ $po->po_number }}</div>
                                <div class="text-[10px] text-slate-500 dark:text-zinc-400 truncate">{{ $po->vendor?->name ?? '-' }}</div>
                            </div>
                            <flux:badge size="sm" :color="$po->status->badgeColor()">{{ $po->status->label() }}</flux:badge>
                        </a>
                    @empty
                        <div class="text-[11px] text-slate-400 py-1">Tidak ada PO cocok.</div>
                    @endforelse
                </div>

                {{-- DO Matches --}}
                <div class="space-y-1.5">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Surat Jalan DO ({{ $deliveries->count() }})</div>
                    @forelse ($deliveries as $deliv)
                        <a href="{{ route('deliveries.show', $deliv) }}" wire:navigate class="flex items-center justify-between gap-2 p-2 rounded-xl bg-slate-50 hover:bg-emerald-50/70 dark:bg-zinc-800/50 dark:hover:bg-emerald-950/40 border border-slate-200/60 dark:border-zinc-700/60 transition">
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5">
                                    <span class="px-1.5 py-0.5 rounded bg-slate-200/80 dark:bg-zinc-700 text-[10px] font-mono font-bold text-slate-700 dark:text-zinc-200">#{{ $deliv->id }}</span>
                                    <span class="text-xs font-bold text-slate-900 dark:text-white truncate">{{ $deliv->delivery_code }}</span>
                                </div>
                                <div class="text-[10px] text-slate-500 dark:text-zinc-400 truncate">{{ $deliv->vendor?->name ?? '-' }} &bull; {{ $deliv->delivery_date?->format('d/m/Y') }}</div>
                            </div>
                            <flux:badge size="sm" :color="$deliv->status->color()">{{ $deliv->status->label() }}</flux:badge>
                        </a>
                    @empty
                        <div class="text-[11px] text-slate-400 py-1">Tidak ada DO cocok.</div>
                    @endforelse
                </div>

                {{-- Invoice Matches --}}
                <div class="space-y-1.5">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Invoice Tagihan ({{ $invoices->count() }})</div>
                    @forelse ($invoices as $inv)
                        <a href="{{ route('invoices.show', $inv) }}" wire:navigate class="flex items-center justify-between gap-2 p-2 rounded-xl bg-slate-50 hover:bg-sky-50/70 dark:bg-zinc-800/50 dark:hover:bg-sky-950/40 border border-slate-200/60 dark:border-zinc-700/60 transition">
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5">
                                    <span class="px-1.5 py-0.5 rounded bg-slate-200/80 dark:bg-zinc-700 text-[10px] font-mono font-bold text-slate-700 dark:text-zinc-200">#{{ $inv->id }}</span>
                                    <span class="text-xs font-bold text-slate-900 dark:text-white truncate">{{ $inv->invoice_number }}</span>
                                </div>
                                <div class="text-[10px] text-slate-500 dark:text-zinc-400 truncate">Rp {{ number_format($inv->total_amount, 0, ',', '.') }} &bull; {{ $inv->vendor?->name ?? '-' }}</div>
                            </div>
                            <flux:badge size="sm" :color="$inv->status->badgeColor()">{{ $inv->status->label() }}</flux:badge>
                        </a>
                    @empty
                        <div class="text-[11px] text-slate-400 py-1">Tidak ada Invoice cocok.</div>
                    @endforelse
                </div>
            </div>
        @else
            <div class="pt-2 border-t border-slate-100 dark:border-zinc-800 text-xs text-slate-400">
                Tidak ditemukan PO, DO, atau Invoice yang cocok dengan "<span class="font-semibold text-slate-600 dark:text-zinc-300">{{ $quickSearch }}</span>".
            </div>
        @endif
    @endif
</div>
