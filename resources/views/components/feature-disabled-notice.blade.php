@props([
    'title' => 'Fitur Dinonaktifkan',
    'description' => 'Saat ini alur transaksi dihentikan sampai proses pembayaran tagihan (Invoice) oleh SPV.',
])

<div class="max-w-3xl mx-auto py-8">
    <div class="rounded-2xl bg-white dark:bg-zinc-900 border border-dashed border-slate-300 dark:border-zinc-700 p-8 text-center shadow-xs space-y-4">
        <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-amber-50 dark:bg-amber-950/50 text-amber-600 dark:text-amber-400 border border-amber-200/70 dark:border-amber-800/60">
            <flux:icon icon="lock-closed" class="size-7" />
        </div>

        <div class="space-y-1.5">
            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800 dark:bg-amber-950/70 dark:text-amber-300 border border-amber-200/60">
                <span>Disabled</span>
                <span>&bull;</span>
                <span class="italic">maybe soon to be develop</span>
            </div>
            <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white pt-1">
                {{ $title }}
            </h1>
            <p class="text-xs sm:text-sm text-slate-500 dark:text-zinc-400 max-w-lg mx-auto leading-relaxed">
                {{ $description }}
            </p>
        </div>

        <div class="pt-2 flex flex-wrap items-center justify-center gap-2.5">
            <a href="{{ route('invoices.index') }}" wire:navigate class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shadow-xs transition">
                <flux:icon icon="document-text" class="size-4" />
                <span>Ke Menu Tagihan (Invoice)</span>
            </a>
            <a href="{{ route('dashboard') }}" wire:navigate class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-zinc-800 dark:hover:bg-zinc-700 text-slate-700 dark:text-zinc-200 text-xs font-semibold transition">
                <flux:icon icon="home" class="size-4" />
                <span>Kembali ke Dashboard</span>
            </a>
        </div>
    </div>
</div>
