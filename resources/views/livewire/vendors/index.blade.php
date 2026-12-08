<div class="space-y-6 max-w-7xl mx-auto w-full min-w-0">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2 sm:gap-2.5">
                <h1 class="text-xl sm:text-2xl font-black tracking-tight text-slate-900 dark:text-white">
                    Vendor &amp; Akun Pengguna
                </h1>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300 border border-indigo-200/60 whitespace-nowrap shrink-0">
                    {{ $totalVendorsCount }} Vendor
                </span>
                @if ($isSuperAdmin)
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-200/60 whitespace-nowrap shrink-0">
                        {{ $totalUsersCount }} Akun
                    </span>
                @endif
            </div>
            <p class="text-xs text-slate-500 dark:text-zinc-400 mt-1">
                Kelola rekanan catering beserta akun login &amp; email notifikasi transaksi dalam satu halaman terpadu.
            </p>
        </div>

        @if ($isSuperAdmin)
            <div class="flex flex-wrap items-center gap-2">
                @if ($tab === 'users')
                    <button
                        type="button"
                        wire:click="createUser()"
                        data-test="create-user-button"
                        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-500 rounded-xl shadow-md shadow-indigo-600/30 transition transform active:scale-95 w-full sm:w-auto cursor-pointer"
                    >
                        <flux:icon icon="user-plus" class="size-4" />
                        <span>Tambah Akun</span>
                    </button>
                @else
                    <button
                        type="button"
                        wire:click="create"
                        data-test="create-vendor-button"
                        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-500 rounded-xl shadow-md shadow-indigo-600/30 transition transform active:scale-95 w-full sm:w-auto cursor-pointer"
                    >
                        <flux:icon icon="plus" class="size-4" />
                        <span>Tambah Vendor &amp; Akun</span>
                    </button>
                @endif
            </div>
        @endif
    </div>

    @if (session()->has('success'))
        <div class="flex items-center gap-3 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm dark:bg-emerald-950/40 dark:border-emerald-800/60 dark:text-emerald-300 shadow-2xs">
            <flux:icon.check-circle class="size-5 shrink-0 text-emerald-600" />
            <span class="font-medium">{{ session('success') }}</span>
        </div>
    @endif

    <!-- Tabs -->
    <div class="border-b border-slate-200 dark:border-zinc-800">
        <nav class="flex gap-2 -mb-px overflow-x-auto" aria-label="Tabs">
            <button
                type="button"
                wire:click="switchTab('vendors')"
                data-test="tab-vendors"
                class="inline-flex items-center gap-2 px-4 py-2.5 text-xs font-bold border-b-2 transition whitespace-nowrap cursor-pointer {{ $tab === 'vendors' ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400 dark:border-indigo-400' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 dark:text-zinc-400 dark:hover:text-zinc-200' }}"
            >
                <flux:icon icon="building-storefront" class="size-4" />
                <span>Rekanan Vendor &amp; Akunnya</span>
                <span class="px-2 py-0.5 text-[10px] rounded-full {{ $tab === 'vendors' ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950/80 dark:text-indigo-300' : 'bg-slate-100 text-slate-600 dark:bg-zinc-800 dark:text-zinc-400' }}">
                    {{ $totalVendorsCount }}
                </span>
            </button>

            @if ($isSuperAdmin)
                <button
                    type="button"
                    wire:click="switchTab('users')"
                    data-test="tab-users"
                    class="inline-flex items-center gap-2 px-4 py-2.5 text-xs font-bold border-b-2 transition whitespace-nowrap cursor-pointer {{ $tab === 'users' ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400 dark:border-indigo-400' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 dark:text-zinc-400 dark:hover:text-zinc-200' }}"
                >
                    <flux:icon icon="users" class="size-4" />
                    <span>Semua Akun Pengguna</span>
                    <span class="px-2 py-0.5 text-[10px] rounded-full {{ $tab === 'users' ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950/80 dark:text-indigo-300' : 'bg-slate-100 text-slate-600 dark:bg-zinc-800 dark:text-zinc-400' }}">
                        {{ $totalUsersCount }}
                    </span>
                </button>
            @endif
        </nav>
    </div>

    @if ($tab === 'vendors')
        <!-- Tab 1: Filter & Search Vendors -->
        <div class="rounded-2xl bg-white dark:bg-zinc-900 border border-slate-200/80 dark:border-zinc-800 p-4 shadow-xs">
            <div class="flex flex-col sm:flex-row gap-3">
                <div class="flex-1 relative">
                    <input
                        type="text"
                        wire:model.live.debounce.300ms="search"
                        placeholder="Cari nama vendor, kontak, alamat, username, atau email akun..."
                        class="w-full pl-9 pr-4 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-hidden"
                    >
                    <flux:icon icon="magnifying-glass" class="size-4 text-slate-400 absolute left-3 top-2.5" />
                </div>
                <div class="w-full sm:w-48">
                    <select wire:model.live="status" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-hidden">
                        <option value="all">Semua Status</option>
                        <option value="active">Aktif</option>
                        <option value="inactive">Nonaktif</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Tab 1: Vendors Table -->
        <div class="w-full max-w-full rounded-2xl bg-white dark:bg-zinc-900 border border-slate-200/80 dark:border-zinc-800 shadow-xs overflow-hidden">
            <div class="w-full max-w-full overflow-x-auto">
                <table class="min-w-[820px] w-full text-left text-sm text-slate-700 dark:text-zinc-300 divide-y divide-slate-100 dark:divide-zinc-800">
                    <thead class="bg-slate-50/80 dark:bg-zinc-800/60 font-bold text-slate-500 dark:text-zinc-400 text-[11px] uppercase tracking-wider whitespace-nowrap">
                        <tr>
                            <th class="px-6 py-3.5">Vendor &amp; Alamat</th>
                            <th class="px-6 py-3.5">Akun Login &amp; Email Notifikasi</th>
                            <th class="px-6 py-3.5 text-center">Total PO</th>
                            <th class="px-6 py-3.5 text-center">Status</th>
                            <th class="px-6 py-3.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-zinc-800">
                        @forelse ($vendors as $vendor)
                            <tr wire:key="vendor-{{ $vendor->id }}" class="hover:bg-slate-50/60 dark:hover:bg-zinc-800/40 transition align-top">
                                <td class="px-6 py-4">
                                    <div class="flex items-start gap-3">
                                        <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-700 font-bold text-xs dark:bg-indigo-950/60 dark:text-indigo-300 border border-indigo-100 dark:border-indigo-900/50">
                                            {{ strtoupper(substr($vendor->name, 0, 2)) }}
                                        </div>
                                        <div class="min-w-0">
                                            <div class="font-bold text-slate-900 dark:text-white">{{ $vendor->name }}</div>
                                            <div class="text-xs text-slate-500 dark:text-zinc-400 mt-0.5">{{ $vendor->contact ?: 'Tanpa nomor kontak' }}</div>
                                            @if ($vendor->address)
                                                <div class="text-[11px] text-slate-400 dark:text-zinc-500 mt-0.5 max-w-xs line-clamp-2">{{ $vendor->address }}</div>
                                            @endif
                                        </div>
                                    </div>
                                </td>

                                <td class="px-6 py-4">
                                    @if ($vendor->users->isNotEmpty())
                                        <div class="space-y-1.5">
                                            @foreach ($vendor->users as $vendorUser)
                                                <div wire:key="vendor-user-{{ $vendorUser->id }}" class="flex items-center justify-between gap-2 rounded-lg border border-slate-200/70 dark:border-zinc-700/70 bg-slate-50/70 dark:bg-zinc-800/50 px-2.5 py-1.5 text-xs">
                                                    <div class="min-w-0">
                                                        <div class="flex items-center gap-1.5 flex-wrap">
                                                            <span class="font-bold text-slate-800 dark:text-zinc-100">{{ $vendorUser->username ?: '-' }}</span>
                                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold {{ $vendorUser->is_active ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/70 dark:text-emerald-300' : 'bg-rose-100 text-rose-700 dark:bg-rose-950/70 dark:text-rose-300' }}">
                                                                {{ $vendorUser->is_active ? 'Aktif' : 'Nonaktif' }}
                                                            </span>
                                                        </div>
                                                        <div class="text-[11px] text-slate-500 dark:text-zinc-400 truncate">{{ $vendorUser->email }}</div>
                                                    </div>
                                                    @if ($isSuperAdmin)
                                                        <button
                                                            type="button"
                                                            wire:click="editUser({{ $vendorUser->id }})"
                                                            class="shrink-0 px-2 py-1 text-[11px] font-semibold text-indigo-600 hover:bg-indigo-50 dark:text-indigo-400 dark:hover:bg-indigo-950/60 rounded-md transition cursor-pointer"
                                                        >
                                                            Kelola
                                                        </button>
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="inline-flex items-center gap-1 text-xs text-amber-600 dark:text-amber-400 italic">
                                            <flux:icon icon="exclamation-triangle" class="size-3.5" />
                                            Belum memiliki akun login
                                        </span>
                                    @endif

                                    @if ($isSuperAdmin)
                                        <button
                                            type="button"
                                            wire:click="createUser({{ $vendor->id }})"
                                            class="mt-2 inline-flex items-center gap-1 text-[11px] font-bold text-indigo-600 hover:text-indigo-700 dark:text-indigo-400 cursor-pointer"
                                        >
                                            <flux:icon icon="plus-circle" class="size-3.5" />
                                            <span>Tambah Akun PIC</span>
                                        </button>
                                    @endif
                                </td>

                                <td class="px-6 py-4 text-center whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-slate-100 text-slate-700 dark:bg-zinc-800 dark:text-zinc-300">
                                        {{ $vendor->purchase_orders_count }} PO
                                    </span>
                                </td>

                                <td class="px-6 py-4 text-center whitespace-nowrap">
                                    @if ($vendor->is_active)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-200/60">
                                            <span class="size-1.5 rounded-full bg-emerald-500"></span>
                                            Aktif
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-rose-50 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300 border border-rose-200/60">
                                            <span class="size-1.5 rounded-full bg-rose-500"></span>
                                            Nonaktif
                                        </span>
                                    @endif
                                </td>

                                <td class="px-6 py-4 text-right space-x-2 whitespace-nowrap">
                                    @can('update', $vendor)
                                        <button type="button" wire:click="edit({{ $vendor->id }})" class="px-2.5 py-1 text-xs font-bold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 rounded-lg dark:bg-indigo-950/60 dark:text-indigo-300 transition cursor-pointer">
                                            Ubah
                                        </button>
                                        <button type="button" wire:click="toggleActive({{ $vendor->id }})" class="px-2.5 py-1 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 dark:bg-zinc-800 dark:text-zinc-300 rounded-lg transition cursor-pointer">
                                            {{ $vendor->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-12 text-center text-slate-400 text-xs">Tidak ada data vendor ditemukan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-slate-100 dark:border-zinc-800">
                {{ $vendors->links() }}
            </div>
        </div>
    @elseif ($tab === 'users' && $isSuperAdmin && $users)
        <!-- Tab 2: Filter & Search Users -->
        <div class="rounded-2xl bg-white dark:bg-zinc-900 border border-slate-200/80 dark:border-zinc-800 p-4 shadow-xs">
            <div class="flex flex-col sm:flex-row gap-3">
                <div class="flex-1 relative">
                    <input
                        type="text"
                        wire:model.live.debounce.300ms="userSearch"
                        placeholder="Cari nama, username, email, atau nama vendor..."
                        class="w-full pl-9 pr-4 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-hidden"
                    >
                    <flux:icon icon="magnifying-glass" class="size-4 text-slate-400 absolute left-3 top-2.5" />
                </div>
                <div class="w-full sm:w-44">
                    <select wire:model.live="userRole" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-hidden">
                        <option value="all">Semua Peran</option>
                        @foreach (App\Enums\UserRole::cases() as $roleCase)
                            <option value="{{ $roleCase->value }}">{{ $roleCase->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="w-full sm:w-40">
                    <select wire:model.live="userStatus" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-hidden">
                        <option value="all">Semua Status</option>
                        <option value="active">Aktif</option>
                        <option value="inactive">Nonaktif</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Tab 2: Users Table -->
        <div class="w-full max-w-full rounded-2xl bg-white dark:bg-zinc-900 border border-slate-200/80 dark:border-zinc-800 shadow-xs overflow-hidden">
            <div class="w-full max-w-full overflow-x-auto">
                <table class="min-w-[760px] w-full text-left text-sm text-slate-700 dark:text-zinc-300 divide-y divide-slate-100 dark:divide-zinc-800 whitespace-nowrap">
                    <thead class="bg-slate-50/80 dark:bg-zinc-800/60 font-bold text-slate-500 dark:text-zinc-400 text-[11px] uppercase tracking-wider">
                        <tr>
                            <th class="px-6 py-3.5">Pengguna</th>
                            <th class="px-6 py-3.5">Username</th>
                            <th class="px-6 py-3.5">Email (Login &amp; Notif)</th>
                            <th class="px-6 py-3.5">Peran &amp; Vendor</th>
                            <th class="px-6 py-3.5 text-center">Status</th>
                            <th class="px-6 py-3.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-zinc-800">
                        @forelse ($users as $account)
                            <tr wire:key="user-row-{{ $account->id }}" class="hover:bg-slate-50/60 dark:hover:bg-zinc-800/40 transition">
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-indigo-600 text-white font-bold text-xs">
                                            {{ $account->initials() }}
                                        </div>
                                        <div>
                                            <div class="font-bold text-slate-900 dark:text-white">{{ $account->name }}</div>
                                            @if ($account->id === auth()->id())
                                                <span class="text-[10px] font-semibold text-indigo-600 dark:text-indigo-400">(Akun Anda saat ini)</span>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 text-xs font-mono font-semibold text-slate-700 dark:text-zinc-200">
                                    {{ $account->username ?: '-' }}
                                </td>
                                <td class="px-6 py-4 text-xs text-slate-600 dark:text-zinc-300">
                                    {{ $account->email }}
                                </td>
                                <td class="px-6 py-4">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold {{ $account->isSuperAdmin() ? 'bg-purple-50 text-purple-700 dark:bg-purple-950/60 dark:text-purple-300' : ($account->isSpv() ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300' : 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300') }}">
                                        {{ $account->role?->label() ?? '-' }}
                                    </span>
                                    @if ($account->vendor)
                                        <div class="text-[11px] text-slate-500 dark:text-zinc-400 mt-0.5">{{ $account->vendor->name }}</div>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-center">
                                    @if ($account->is_active)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-200/60">
                                            <span class="size-1.5 rounded-full bg-emerald-500"></span>
                                            Aktif
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-rose-50 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300 border border-rose-200/60">
                                            <span class="size-1.5 rounded-full bg-rose-500"></span>
                                            Nonaktif
                                        </span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-right space-x-2">
                                    <button type="button" wire:click="editUser({{ $account->id }})" class="px-2.5 py-1 text-xs font-bold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 rounded-lg dark:bg-indigo-950/60 dark:text-indigo-300 transition cursor-pointer">
                                        Ubah
                                    </button>
                                    @can('toggleActive', $account)
                                        <button type="button" wire:click="toggleUserActive({{ $account->id }})" class="px-2.5 py-1 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 dark:bg-zinc-800 dark:text-zinc-300 rounded-lg transition cursor-pointer">
                                            {{ $account->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-12 text-center text-slate-400 text-xs">Tidak ada akun pengguna ditemukan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-slate-100 dark:border-zinc-800">
                {{ $users->links() }}
            </div>
        </div>
    @endif

    <!-- Modal 1: Vendor + Optional Instant Account Onboarding -->
    @if ($showModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm overflow-y-auto">
            <div class="bg-white dark:bg-zinc-900 rounded-2xl shadow-2xl border border-slate-200 dark:border-zinc-800 w-full max-w-xl p-6 space-y-4 my-auto">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-zinc-800 pb-3">
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">
                        {{ $editingVendorId ? 'Ubah Data Vendor' : 'Tambah Vendor & Akun Baru' }}
                    </h3>
                    <button type="button" wire:click="$set('showModal', false)" class="text-slate-400 hover:text-slate-600 text-lg leading-none cursor-pointer">&times;</button>
                </div>

                <form wire:submit="save" class="space-y-4">
                    <div class="space-y-3">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-zinc-300 mb-1.5">Nama Vendor *</label>
                            <input type="text" wire:model="name" placeholder="Contoh: CV Yulia Catering" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-hidden">
                            @error('name') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-zinc-300 mb-1.5">Kontak / No. Telepon</label>
                                <input type="text" wire:model="contact" placeholder="0812-xxxx-xxxx" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-hidden">
                                @error('contact') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div class="flex items-end pb-2">
                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                                    <span class="text-xs font-medium text-slate-700 dark:text-zinc-300">Status Vendor Aktif</span>
                                </label>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-zinc-300 mb-1.5">Alamat Lengkap</label>
                            <textarea wire:model="address" rows="2" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-hidden"></textarea>
                            @error('address') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    @if (! $editingVendorId && $isSuperAdmin)
                        <div class="rounded-xl border border-indigo-200/80 dark:border-indigo-900/60 bg-indigo-50/40 dark:bg-indigo-950/20 p-4 space-y-3">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" wire:model.live="create_account" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                                <span class="text-xs font-bold text-indigo-900 dark:text-indigo-200">Sekaligus buatkan akun login &amp; email notifikasi vendor</span>
                            </label>

                            @if ($create_account)
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                                    <div>
                                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-700 dark:text-zinc-300 mb-1">Nama PIC (Opsional)</label>
                                        <input type="text" wire:model="account_name" placeholder="Default: Admin [Nama Vendor]" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl bg-white dark:bg-zinc-800 dark:border-zinc-700 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-hidden">
                                        @error('account_name') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                                    </div>

                                    <div>
                                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-700 dark:text-zinc-300 mb-1">Username Login *</label>
                                        <input type="text" wire:model="account_username" placeholder="misal: yuliacatering" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl bg-white dark:bg-zinc-800 dark:border-zinc-700 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-hidden">
                                        @error('account_username') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                                    </div>

                                    <div>
                                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-700 dark:text-zinc-300 mb-1">Email (Login &amp; Notif) *</label>
                                        <input type="email" wire:model="account_email" placeholder="catering@email.com" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl bg-white dark:bg-zinc-800 dark:border-zinc-700 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-hidden">
                                        @error('account_email') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                                    </div>

                                    <div>
                                        <div class="flex items-center justify-between mb-1">
                                            <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-700 dark:text-zinc-300">Kata Sandi Awal *</label>
                                            <button type="button" wire:click="generateAccountPassword" class="text-[10px] font-bold text-indigo-600 hover:underline dark:text-indigo-400 cursor-pointer">Acak Sandi</button>
                                        </div>
                                        <input type="text" wire:model="account_password" placeholder="Minimal 8 karakter" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl bg-white dark:bg-zinc-800 dark:border-zinc-700 dark:text-white font-mono focus:ring-2 focus:ring-indigo-500 focus:outline-hidden">
                                        @error('account_password') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endif

                    <div class="flex justify-end gap-2.5 pt-3 border-t border-slate-100 dark:border-zinc-800">
                        <button type="button" wire:click="$set('showModal', false)" class="px-4 py-2 text-xs font-semibold text-slate-600 bg-slate-100 rounded-xl hover:bg-slate-200 transition dark:bg-zinc-800 dark:text-zinc-300 cursor-pointer">
                            Batal
                        </button>
                        <button type="submit" class="px-5 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-500 rounded-xl shadow-xs transition cursor-pointer">
                            {{ $editingVendorId ? 'Simpan Perubahan' : 'Simpan Vendor' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Modal 2: Create / Edit User Account -->
    @if ($showUserModal && $isSuperAdmin)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm overflow-y-auto">
            <div class="bg-white dark:bg-zinc-900 rounded-2xl shadow-2xl border border-slate-200 dark:border-zinc-800 w-full max-w-lg p-6 space-y-4 my-auto">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-zinc-800 pb-3">
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">
                        {{ $editingUserId ? 'Ubah Akun Pengguna' : 'Tambah Akun Pengguna Baru' }}
                    </h3>
                    <button type="button" wire:click="$set('showUserModal', false)" class="text-slate-400 hover:text-slate-600 text-lg leading-none cursor-pointer">&times;</button>
                </div>

                <form wire:submit="saveUser" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-zinc-300 mb-1.5">Nama Lengkap *</label>
                        <input type="text" wire:model="user_name" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-hidden">
                        @error('user_name') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-zinc-300 mb-1.5">Username *</label>
                            <input type="text" wire:model="user_username" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-hidden">
                            @error('user_username') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-zinc-300 mb-1.5">Email (Login &amp; Notif) *</label>
                            <input type="email" wire:model="user_email" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-hidden">
                            @error('user_email') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-zinc-300 mb-1.5">Peran (Role) *</label>
                            <select wire:model.live="user_role" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-hidden">
                                @foreach (App\Enums\UserRole::cases() as $roleCase)
                                    <option value="{{ $roleCase->value }}">{{ $roleCase->label() }}</option>
                                @endforeach
                            </select>
                            @error('user_role') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        @if ($user_role === App\Enums\UserRole::VENDOR->value)
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-zinc-300 mb-1.5">Perusahaan Vendor *</label>
                                <select wire:model="user_vendor_id" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-hidden">
                                    <option value="">-- Pilih Vendor --</option>
                                    @foreach ($allVendors as $vOption)
                                        <option value="{{ $vOption->id }}">
                                            {{ $vOption->name }}{{ $vOption->is_active ? '' : ' (Nonaktif)' }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('user_vendor_id') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                        @endif
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-zinc-300">
                                {{ $editingUserId ? 'Kata Sandi Baru (Kosongkan jika tidak diubah)' : 'Kata Sandi *' }}
                            </label>
                            <button type="button" wire:click="generateUserPassword" class="text-[11px] font-bold text-indigo-600 hover:underline dark:text-indigo-400 cursor-pointer">Acak Sandi</button>
                        </div>
                        <input type="text" wire:model="user_password" placeholder="{{ $editingUserId ? 'Isi hanya jika ingin reset kata sandi' : 'Minimal 8 karakter' }}" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl dark:bg-zinc-800 dark:border-zinc-700 dark:text-white font-mono focus:ring-2 focus:ring-indigo-500 focus:outline-hidden">
                        @error('user_password') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div class="flex items-center gap-2 pt-1">
                        <input type="checkbox" id="user_is_active" wire:model="user_is_active" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <label for="user_is_active" class="text-xs font-medium text-slate-700 dark:text-zinc-300">Status Akun Aktif (dapat login &amp; menerima notifikasi)</label>
                    </div>
                    @error('user_is_active') <span class="text-xs text-rose-600 mt-1 block">{{ $message }}</span> @enderror

                    <div class="flex justify-end gap-2.5 pt-3 border-t border-slate-100 dark:border-zinc-800">
                        <button type="button" wire:click="$set('showUserModal', false)" class="px-4 py-2 text-xs font-semibold text-slate-600 bg-slate-100 rounded-xl hover:bg-slate-200 transition dark:bg-zinc-800 dark:text-zinc-300 cursor-pointer">
                            Batal
                        </button>
                        <button type="submit" class="px-5 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-500 rounded-xl shadow-xs transition cursor-pointer">
                            {{ $editingUserId ? 'Simpan Perubahan' : 'Buat Akun' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
