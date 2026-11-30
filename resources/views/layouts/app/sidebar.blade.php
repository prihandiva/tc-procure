<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark w-full max-w-full overflow-x-clip">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen w-full max-w-full bg-slate-50/70 text-slate-900 dark:bg-zinc-950 dark:text-zinc-100 antialiased selection:bg-indigo-500 selection:text-white font-sans overflow-x-clip">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-slate-200/80 bg-white dark:border-zinc-800 dark:bg-zinc-900 shadow-xs">
            <flux:sidebar.header class="pb-2">
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <div class="px-3 pb-3">
                <div class="flex items-center justify-between rounded-lg bg-indigo-50/80 px-2.5 py-1.5 text-xs dark:bg-indigo-950/40 border border-indigo-100 dark:border-indigo-900/50">
                    <span class="font-medium text-indigo-900 dark:text-indigo-200 text-[11px]">Training Center</span>
                    <span class="inline-flex items-center gap-1 text-[10px] font-semibold text-indigo-700 dark:text-indigo-300">
                        <span class="size-1.5 rounded-full bg-emerald-500"></span> Live
                    </span>
                </div>
            </div>

            <flux:sidebar.nav>
                <flux:sidebar.group heading="Operasional & Transaksi" class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        Dashboard
                    </flux:sidebar.item>

                    <flux:sidebar.item icon="clipboard-document-list" :href="route('purchase-orders.index')" :current="request()->routeIs('purchase-orders.*')" wire:navigate>
                        Purchase Order (PO)
                    </flux:sidebar.item>

                    <flux:sidebar.item icon="truck" :href="route('deliveries.index')" :current="request()->routeIs('deliveries.*')" wire:navigate>
                        Pengiriman (DO)
                    </flux:sidebar.item>

                    <flux:sidebar.item icon="document-text" :href="route('invoices.index')" :current="request()->routeIs('invoices.*')" wire:navigate>
                        Tagihan (Invoice)
                    </flux:sidebar.item>

                    <div
                        aria-disabled="true"
                        title="maybe soon to be develop"
                        class="flex items-start gap-2.5 px-3 py-2 rounded-lg text-xs text-slate-400 dark:text-zinc-500 bg-slate-100/70 dark:bg-zinc-800/40 opacity-75 cursor-not-allowed select-none"
                        data-test="disabled-nav-payment-requests"
                    >
                        <flux:icon icon="banknotes" class="size-4 shrink-0 mt-0.5 text-slate-400 dark:text-zinc-500" />
                        <div class="min-w-0 leading-tight">
                            <div class="font-medium truncate">Payment Request (PR)</div>
                            <div class="text-[10px] font-semibold italic text-amber-600 dark:text-amber-400">maybe soon to be develop</div>
                        </div>
                    </div>

                    <div
                        aria-disabled="true"
                        title="maybe soon to be develop"
                        class="flex items-start gap-2.5 px-3 py-2 rounded-lg text-xs text-slate-400 dark:text-zinc-500 bg-slate-100/70 dark:bg-zinc-800/40 opacity-75 cursor-not-allowed select-none"
                        data-test="disabled-nav-postings"
                    >
                        <flux:icon icon="check-badge" class="size-4 shrink-0 mt-0.5 text-slate-400 dark:text-zinc-500" />
                        <div class="min-w-0 leading-tight">
                            <div class="font-medium truncate">Dokumen Posting SAP</div>
                            <div class="text-[10px] font-semibold italic text-amber-600 dark:text-amber-400">maybe soon to be develop</div>
                        </div>
                    </div>

                    <flux:sidebar.item icon="document-chart-bar" :href="route('reports.index')" :current="request()->routeIs('reports.*')" wire:navigate>
                        Laporan & Ekspor
                    </flux:sidebar.item>
                </flux:sidebar.group>

                @if (auth()->user()->isSuperAdmin())
                    <flux:sidebar.group heading="Master Data & Konfigurasi" class="grid mt-2">
                        <flux:sidebar.item icon="building-storefront" :href="route('vendors.index')" :current="request()->routeIs('vendors.*')" wire:navigate>
                            Vendor &amp; Akun
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="cube" :href="route('items.index')" :current="request()->routeIs('items.*')" wire:navigate>
                            Master Item Snack
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="shield-check" :href="route('audit-logs.index')" :current="request()->routeIs('audit-logs.*')" wire:navigate>
                            Riwayat Audit
                        </flux:sidebar.item>

                        <div
                            aria-disabled="true"
                            title="maybe soon to be develop"
                            class="flex items-start gap-2.5 px-3 py-2 rounded-lg text-xs text-slate-400 dark:text-zinc-500 bg-slate-100/70 dark:bg-zinc-800/40 opacity-75 cursor-not-allowed select-none"
                            data-test="disabled-nav-payment-stages"
                        >
                            <flux:icon icon="queue-list" class="size-4 shrink-0 mt-0.5 text-slate-400 dark:text-zinc-500" />
                            <div class="min-w-0 leading-tight">
                                <div class="font-medium truncate">Tahapan Pembayaran</div>
                                <div class="text-[10px] font-semibold italic text-amber-600 dark:text-amber-400">maybe soon to be develop</div>
                            </div>
                        </div>
                    </flux:sidebar.group>
                @endif

                <flux:sidebar.group heading="Informasi & Bantuan" class="grid mt-2">
                    <flux:sidebar.item icon="question-mark-circle" :href="route('help')" :current="request()->routeIs('help')" wire:navigate>
                        Bantuan & Panduan
                    </flux:sidebar.item>
                </flux:sidebar.group>
            </flux:sidebar.nav>

            <flux:spacer />

            <div class="px-2 pt-2">
                <a href="https://github.com/prihandiva/tc-procure" target="_blank" rel="noopener noreferrer" class="flex items-center justify-between px-3 py-2 text-xs font-medium text-slate-600 dark:text-zinc-400 rounded-lg hover:bg-slate-100 dark:hover:bg-zinc-800 transition">
                    <span class="flex items-center gap-2">
                        <flux:icon icon="folder-git-2" class="size-4 text-slate-500" />
                        GitHub Repo
                    </span>
                    <span class="text-[10px] text-slate-400">v1.0</span>
                </a>
            </div>

            <div class="p-2 space-y-2">
                <x-desktop-user-menu :name="auth()->user()->name" />

                <form method="POST" action="{{ route('logout') }}" class="w-full">
                    @csrf
                    <button
                        type="submit"
                        class="w-full flex items-center justify-center gap-2 px-3 py-2 rounded-xl text-xs font-bold text-rose-600 dark:text-rose-400 bg-rose-50/80 hover:bg-rose-100 dark:bg-rose-950/30 dark:hover:bg-rose-950/60 border border-rose-200/70 dark:border-rose-900/50 transition cursor-pointer"
                        data-test="sidebar-logout-button"
                    >
                        <flux:icon icon="arrow-right-start-on-rectangle" class="size-4 shrink-0" />
                        <span>Keluar (Log out)</span>
                    </button>
                </form>
            </div>
        </flux:sidebar>

        <!-- Top Application Header with Live Indonesian Server Clock, Notifications & Logout -->
        <flux:header class="border-b border-slate-200/80 bg-white/95 dark:border-zinc-800 dark:bg-zinc-900/95 backdrop-blur-md sticky top-0 z-40 w-full max-w-full !px-2 sm:!px-6 lg:!px-8 py-2 sm:py-2.5 flex items-center justify-between gap-1 sm:gap-3 min-w-0">
            <!-- Left: Mobile Toggle & Branding / Desktop Subtitle -->
            <div class="flex items-center gap-1 sm:gap-2.5 min-w-0 shrink">
                <flux:sidebar.toggle class="lg:hidden shrink-0" icon="bars-2" inset="left" />
                <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-1.5 sm:gap-2 lg:hidden min-w-0">
                    <div class="flex size-7 items-center justify-center rounded-lg bg-gradient-to-tr from-indigo-600 to-indigo-500 text-white shadow-xs shrink-0">
                        <x-app-logo-icon class="size-3.5 text-white" />
                    </div>
                    <span class="font-extrabold text-[11px] sm:text-sm tracking-tight text-slate-900 dark:text-white truncate max-w-[68px] sm:max-w-none">TC-Procure</span>
                </a>

                <div class="hidden lg:flex items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300 border border-indigo-200/60">
                        <span class="size-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        TC-Procure
                    </span>
                    <span class="text-xs text-slate-400 font-medium">Sistem Pengadaan & Verifikasi Catering</span>
                </div>
            </div>

            <!-- Center: Live Indonesian Server Clock -->
            <div class="flex items-center justify-center shrink-0">
                <x-live-server-clock />
            </div>

            <!-- Right: Role Context, Notification Bell, User Profile & Direct Logout -->
            <div class="flex items-center gap-1 sm:gap-2.5 shrink-0">
                <div class="hidden md:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold {{ auth()->user()->isVendor() ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-200/60' : (auth()->user()->isSuperAdmin() ? 'bg-purple-50 text-purple-700 dark:bg-purple-950/60 dark:text-purple-300 border border-purple-200/60' : 'bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300 border border-indigo-200/60') }}">
                    <span class="size-1.5 rounded-full {{ auth()->user()->isVendor() ? 'bg-emerald-500' : (auth()->user()->isSuperAdmin() ? 'bg-purple-500' : 'bg-indigo-500') }}"></span>
                    <span>{{ auth()->user()->role?->label() }}</span>
                    @if (auth()->user()->isVendor() && auth()->user()->vendor)
                        <span class="text-slate-300 dark:text-zinc-600">&bull;</span>
                        <span class="max-w-[120px] truncate font-medium text-slate-600 dark:text-zinc-300">{{ auth()->user()->vendor->name }}</span>
                    @endif
                </div>

                <!-- Header Notification Bell (PO, DO & Invoice Queue) -->
                <livewire:components.header-notifications />

                <flux:dropdown position="top" align="end">
                    <div class="flex items-center gap-1 cursor-pointer p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-zinc-800 transition">
                        <div class="flex size-7 items-center justify-center rounded-lg bg-indigo-600 font-bold text-white text-xs shadow-xs shrink-0">
                            {{ auth()->user()->initials() }}
                        </div>
                        <flux:icon icon="chevron-down" class="size-3 text-slate-400 shrink-0 hidden sm:block" />
                    </div>

                    <flux:menu class="w-56">
                        <div class="p-2 border-b border-slate-100 dark:border-zinc-800">
                            <div class="font-bold text-xs text-slate-900 dark:text-white">{{ auth()->user()->name }}</div>
                            <div class="text-[11px] text-slate-400 truncate">{{ auth()->user()->email }}</div>
                            <div class="mt-1">
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300">
                                    {{ auth()->user()->role?->label() }}
                                </span>
                            </div>
                        </div>

                        <flux:menu.radio.group>
                            <flux:menu.item :href="route('help')" icon="question-mark-circle" wire:navigate>
                                {{ __('Bantuan & Panduan') }}
                            </flux:menu.item>
                            <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                                {{ __('Settings') }}
                            </flux:menu.item>
                        </flux:menu.radio.group>

                        <flux:menu.separator />

                        <form method="POST" action="{{ route('logout') }}" class="w-full">
                            @csrf
                            <flux:menu.item
                                as="button"
                                type="submit"
                                icon="arrow-right-start-on-rectangle"
                                class="w-full cursor-pointer text-rose-600 hover:!bg-rose-50 dark:hover:!bg-rose-950/30"
                                data-test="logout-button"
                            >
                                {{ __('Log out') }}
                            </flux:menu.item>
                        </form>
                    </flux:menu>
                </flux:dropdown>

                <!-- Directly Visible Logout Button -->
                <form method="POST" action="{{ route('logout') }}" class="inline-flex shrink-0">
                    @csrf
                    <button
                        type="submit"
                        title="Keluar dari Aplikasi (Log out)"
                        class="inline-flex items-center justify-center gap-1.5 h-8 sm:h-9 px-2 sm:px-2.5 rounded-lg text-xs font-bold text-rose-600 dark:text-rose-400 bg-rose-50/90 hover:bg-rose-100 dark:bg-rose-950/40 dark:hover:bg-rose-950/70 border border-rose-200/70 dark:border-rose-900/50 transition cursor-pointer shrink-0"
                        data-test="header-logout-button"
                    >
                        <flux:icon icon="arrow-right-start-on-rectangle" class="size-3.5 sm:size-4 shrink-0" />
                        <span class="hidden sm:inline">Keluar</span>
                    </button>
                </form>
            </div>
        </flux:header>

        {{ $slot }}

        <!-- SweetAlert Style Toast Notification -->
        <x-sweet-alert />

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
