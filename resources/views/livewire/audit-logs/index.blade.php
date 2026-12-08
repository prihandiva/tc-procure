<div class="space-y-6 max-w-7xl mx-auto w-full min-w-0">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2 sm:gap-2.5">
                <h1 class="text-xl sm:text-2xl font-black tracking-tight text-slate-900 dark:text-white">Riwayat Audit Sistem</h1>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300 border border-indigo-200/60">
                    {{ $logs->total() }} Log
                </span>
            </div>
            <p class="text-xs text-slate-500 dark:text-zinc-400 mt-1">
                Rekam jejak seluruh aksi kritis (PO, DO, Invoice, Pembayaran, Vendor, dan Akun Pengguna) beserta perubahan data dan IP asal.
            </p>
        </div>

        <button
            type="button"
            wire:click="resetFilters"
            class="inline-flex items-center justify-center gap-1.5 px-4 py-2 text-xs font-bold text-slate-600 bg-white hover:bg-slate-100 rounded-xl border border-slate-200/80 dark:bg-zinc-800 dark:text-zinc-300 dark:border-zinc-700 transition shadow-2xs w-full sm:w-auto cursor-pointer"
        >
            <span>Reset Filter</span>
        </button>
    </div>

    <!-- Filter Bar -->
    <div class="rounded-2xl bg-white dark:bg-zinc-900 border border-slate-200/80 dark:border-zinc-800 p-4 shadow-xs">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <div class="lg:col-span-2 relative">
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Cari nama pengguna, username, aksi, atau IP..."
                    class="w-full pl-9 pr-4 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-hidden"
                >
                <flux:icon icon="magnifying-glass" class="size-4 text-slate-400 absolute left-3 top-2.5" />
            </div>

            <div>
                <select wire:model.live="entity" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white">
                    <option value="all">Semua Entitas</option>
                    <option value="PurchaseOrder">Purchase Order</option>
                    <option value="Delivery">Delivery (DO)</option>
                    <option value="Invoice">Invoice</option>
                    <option value="Vendor">Vendor</option>
                    <option value="User">User / Akun</option>
                    <option value="Item">Master Item</option>
                </select>
            </div>

            <div>
                <select wire:model.live="action" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white">
                    <option value="all">Semua Aksi</option>
                    @foreach ($availableActions as $act)
                        <option value="{{ $act }}">{{ $act }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-center gap-2">
                <input type="date" wire:model.live="date_from" class="w-full px-2 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white" title="Dari tanggal">
                <input type="date" wire:model.live="date_to" class="w-full px-2 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white" title="Sampai tanggal">
            </div>
        </div>
    </div>

    <!-- Table -->
    <div class="w-full max-w-full rounded-2xl bg-white dark:bg-zinc-900 border border-slate-200/80 dark:border-zinc-800 shadow-xs overflow-hidden">
        <div class="w-full max-w-full overflow-x-auto">
            <table class="min-w-[820px] w-full text-left text-xs text-slate-700 dark:text-zinc-300 divide-y divide-slate-100 dark:divide-zinc-800">
                <thead class="bg-slate-50/80 dark:bg-zinc-800/60 font-bold text-slate-500 dark:text-zinc-400 text-[11px] uppercase tracking-wider whitespace-nowrap">
                    <tr>
                        <th class="px-5 py-3.5">Waktu</th>
                        <th class="px-5 py-3.5">Pelaku (User)</th>
                        <th class="px-5 py-3.5">Aksi &amp; Entitas</th>
                        <th class="px-5 py-3.5">Detail Perubahan</th>
                        <th class="px-5 py-3.5">IP Address</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-zinc-800">
                    @forelse ($logs as $log)
                        <tr wire:key="audit-{{ $log->id }}" class="hover:bg-slate-50/60 dark:hover:bg-zinc-800/40 transition align-top">
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <div class="font-semibold text-slate-900 dark:text-white">{{ $log->created_at?->format('d/m/Y') }}</div>
                                <div class="text-[11px] font-mono text-slate-400">{{ $log->created_at?->format('H:i:s') }}</div>
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                @if ($log->user)
                                    <div class="font-bold text-slate-900 dark:text-white">{{ $log->user->name }}</div>
                                    <div class="text-[11px] text-slate-500 dark:text-zinc-400">
                                        {{ $log->user->username ?: $log->user->email }} &bull; {{ $log->user->role?->label() }}
                                    </div>
                                @else
                                    <span class="text-slate-400 italic">Sistem / CLI</span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300">
                                    {{ $log->action }}
                                </span>
                                <div class="text-[11px] font-mono text-slate-500 mt-1">
                                    {{ class_basename((string) ($log->auditable_type ?? 'Model')) }} #{{ $log->auditable_id ?? '-' }}
                                </div>
                            </td>
                            <td class="px-5 py-3.5 max-w-md">
                                @if (! empty($log->old_values))
                                    <div class="text-[11px] text-rose-600 dark:text-rose-400 font-mono break-all mb-1">
                                        Sebelum: {{ json_encode($log->old_values, JSON_UNESCAPED_UNICODE) }}
                                    </div>
                                @endif
                                @if (! empty($log->new_values))
                                    <div class="text-[11px] text-emerald-700 dark:text-emerald-400 font-mono break-all">
                                        Sesudah: {{ json_encode($log->new_values, JSON_UNESCAPED_UNICODE) }}
                                    </div>
                                @endif
                                @if (empty($log->old_values) && empty($log->new_values))
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap font-mono text-[11px] text-slate-500">
                                {{ $log->ip_address ?: '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-12 text-center text-slate-400">Belum ada riwayat audit yang sesuai filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($logs->hasPages())
            <div class="p-4 border-t border-slate-100 dark:border-zinc-800">
                {{ $logs->links() }}
            </div>
        @endif
    </div>
</div>
