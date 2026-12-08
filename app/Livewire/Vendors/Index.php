<?php

namespace App\Livewire\Vendors;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $tab = 'vendors'; // vendors | users

    // Tab 1: Vendors filters
    public string $search = '';

    public string $status = 'all';

    // Tab 2: Users filters
    public string $userSearch = '';

    public string $userRole = 'all';

    public string $userStatus = 'all';

    // Vendor Form Modal state
    public bool $showModal = false;

    public ?int $editingVendorId = null;

    public string $name = '';

    public string $contact = '';

    public string $address = '';

    public bool $is_active = true;

    // Optional instant vendor account fields when creating a new vendor (enabled in UI via create())
    public bool $create_account = false;

    public string $account_name = '';

    public string $account_username = '';

    public string $account_email = '';

    public string $account_password = '';

    // User Form Modal state
    public bool $showUserModal = false;

    public ?int $editingUserId = null;

    public string $user_name = '';

    public string $user_username = '';

    public string $user_email = '';

    public string $user_role = 'vendor';

    public ?int $user_vendor_id = null;

    public string $user_password = '';

    public bool $user_is_active = true;

    public function mount(): void
    {
        Gate::authorize('viewAny', Vendor::class);

        if ($this->tab === 'users') {
            Gate::authorize('viewAny', User::class);
        } elseif ($this->tab !== 'vendors') {
            $this->tab = 'vendors';
        }
    }

    public function switchTab(string $tab): void
    {
        if ($tab === 'users') {
            Gate::authorize('viewAny', User::class);
            $this->tab = 'users';
        } else {
            $this->tab = 'vendors';
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage('vendorsPage');
    }

    public function updatingStatus(): void
    {
        $this->resetPage('vendorsPage');
    }

    public function updatingUserSearch(): void
    {
        $this->resetPage('usersPage');
    }

    public function updatingUserRole(): void
    {
        $this->resetPage('usersPage');
    }

    public function updatingUserStatus(): void
    {
        $this->resetPage('usersPage');
    }

    public function updatedUserRole(string $value): void
    {
        if ($value !== UserRole::VENDOR->value) {
            $this->user_vendor_id = null;
        }
    }

    public function generateAccountPassword(): void
    {
        $this->account_password = Str::password(10, letters: true, numbers: true, symbols: false);
    }

    public function generateUserPassword(): void
    {
        $this->user_password = Str::password(10, letters: true, numbers: true, symbols: false);
    }

    public function create(): void
    {
        Gate::authorize('create', Vendor::class);

        $this->resetValidation();
        $this->reset([
            'name',
            'contact',
            'address',
            'editingVendorId',
            'account_name',
            'account_username',
            'account_email',
            'account_password',
        ]);
        $this->is_active = true;
        $this->create_account = true;
        $this->showModal = true;
    }

    public function edit(Vendor $vendor): void
    {
        Gate::authorize('update', $vendor);

        $this->resetValidation();
        $this->editingVendorId = $vendor->id;
        $this->name = $vendor->name;
        $this->contact = $vendor->contact ?? '';
        $this->address = $vendor->address ?? '';
        $this->is_active = $vendor->is_active;
        $this->create_account = false;
        $this->showModal = true;
    }

    public function save(): void
    {
        if ($this->editingVendorId) {
            $vendor = Vendor::findOrFail($this->editingVendorId);
            Gate::authorize('update', $vendor);

            $this->validate([
                'name' => ['required', 'string', 'min:3', 'max:255'],
                'contact' => ['nullable', 'string', 'max:100'],
                'address' => ['nullable', 'string', 'max:500'],
                'is_active' => ['boolean'],
            ]);

            DB::transaction(function () use ($vendor): void {
                $oldValues = $vendor->only(['name', 'contact', 'address', 'is_active']);
                $vendor->update([
                    'name' => trim($this->name),
                    'contact' => $this->contact ? trim($this->contact) : null,
                    'address' => $this->address ? trim($this->address) : null,
                    'is_active' => $this->is_active,
                ]);

                AuditLog::log('updated', $vendor, $vendor->only(['name', 'contact', 'address', 'is_active']), $oldValues);
            });
            session()->flash('success', 'Data vendor berhasil diperbarui.');
            $this->showModal = false;

            return;
        }

        Gate::authorize('create', Vendor::class);

        if ($this->create_account) {
            Gate::authorize('create', User::class);
            $this->account_username = Str::lower(trim($this->account_username));
            $this->account_email = Str::lower(trim($this->account_email));
        }

        $rules = [
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'contact' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
            'create_account' => ['boolean'],
        ];

        if ($this->create_account) {
            $rules['account_name'] = ['nullable', 'string', 'min:2', 'max:255'];
            $rules['account_username'] = ['required', 'string', 'min:3', 'max:50', 'alpha_dash', Rule::unique('users', 'username')];
            $rules['account_email'] = ['required', 'email', 'max:255', Rule::unique('users', 'email')];
            $rules['account_password'] = ['required', 'string', 'min:8', 'max:100'];
        }

        $this->validate($rules, [
            'name.required' => 'Nama vendor wajib diisi.',
            'account_username.required' => 'Username login akun vendor wajib diisi.',
            'account_username.alpha_dash' => 'Username hanya boleh berisi huruf, angka, tanda hubung (-), atau garis bawah (_).',
            'account_username.unique' => 'Username ini sudah digunakan oleh akun lain.',
            'account_email.required' => 'Email login & notifikasi vendor wajib diisi.',
            'account_email.email' => 'Format alamat email tidak valid.',
            'account_email.unique' => 'Alamat email ini sudah terdaftar pada akun lain.',
            'account_password.required' => 'Kata sandi awal akun vendor wajib diisi.',
            'account_password.min' => 'Kata sandi minimal 8 karakter.',
        ]);

        $createdUser = null;

        $vendor = DB::transaction(function () use (&$createdUser): Vendor {
            $vendor = Vendor::create([
                'name' => trim($this->name),
                'contact' => $this->contact ? trim($this->contact) : null,
                'address' => $this->address ? trim($this->address) : null,
                'is_active' => $this->is_active,
            ]);

            AuditLog::log('created', $vendor, $vendor->only(['name', 'contact', 'address', 'is_active']));

            if ($this->create_account) {
                $picName = trim($this->account_name) !== ''
                    ? trim($this->account_name)
                    : 'Admin '.$vendor->name;

                $createdUser = User::create([
                    'name' => $picName,
                    'username' => $this->account_username,
                    'email' => $this->account_email,
                    'password' => $this->account_password,
                    'role' => UserRole::VENDOR,
                    'vendor_id' => $vendor->id,
                    'is_active' => true,
                ]);
                $createdUser->forceFill(['email_verified_at' => now()])->save();

                AuditLog::log('created', $createdUser, [
                    'name' => $createdUser->name,
                    'username' => $createdUser->username,
                    'email' => $createdUser->email,
                    'role' => UserRole::VENDOR->value,
                    'vendor_id' => $vendor->id,
                ]);
            }

            return $vendor;
        });

        if ($createdUser instanceof User) {
            session()->flash('success', "Vendor {$vendor->name} & akun login ({$createdUser->username} / {$createdUser->email}) berhasil dibuat.");
        } else {
            session()->flash('success', "Vendor {$vendor->name} berhasil ditambahkan.");
        }

        $this->showModal = false;
    }

    public function toggleActive(Vendor $vendor): void
    {
        Gate::authorize('update', $vendor);

        DB::transaction(function () use ($vendor): void {
            $vendor->update(['is_active' => ! $vendor->is_active]);
            AuditLog::log('status_toggled', $vendor, ['is_active' => $vendor->is_active]);
        });

        session()->flash('success', 'Status vendor diperbarui.');
    }

    public function createUser(?int $vendorId = null): void
    {
        Gate::authorize('create', User::class);

        $this->resetValidation();
        $this->reset([
            'editingUserId',
            'user_name',
            'user_username',
            'user_email',
            'user_password',
        ]);

        $this->user_is_active = true;

        if ($vendorId !== null) {
            $vendor = Vendor::findOrFail($vendorId);
            $this->user_role = UserRole::VENDOR->value;
            $this->user_vendor_id = $vendor->id;
            $this->user_name = 'Admin '.$vendor->name;
        } else {
            $this->user_role = UserRole::VENDOR->value;
            $this->user_vendor_id = null;
        }

        $this->showUserModal = true;
    }

    public function editUser(User $user): void
    {
        Gate::authorize('update', $user);

        $this->resetValidation();
        $this->editingUserId = $user->id;
        $this->user_name = $user->name;
        $this->user_username = $user->username ?? '';
        $this->user_email = $user->email;
        $this->user_role = $user->role->value;
        $this->user_vendor_id = $user->vendor_id;
        $this->user_password = '';
        $this->user_is_active = $user->is_active;
        $this->showUserModal = true;
    }

    public function saveUser(): void
    {
        $this->user_username = Str::lower(trim($this->user_username));
        $this->user_email = Str::lower(trim($this->user_email));

        if ($this->user_role !== UserRole::VENDOR->value) {
            $this->user_vendor_id = null;
        }

        if ($this->editingUserId) {
            $targetUser = User::findOrFail($this->editingUserId);
            Gate::authorize('update', $targetUser);

            if ($targetUser->id === Auth::id()) {
                if (! $this->user_is_active) {
                    throw ValidationException::withMessages([
                        'user_is_active' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.',
                    ]);
                }

                if ($this->user_role !== UserRole::SUPERADMIN->value) {
                    throw ValidationException::withMessages([
                        'user_role' => 'Anda tidak dapat mengubah peran akun Superadmin yang sedang digunakan.',
                    ]);
                }
            }
        } else {
            Gate::authorize('create', User::class);
            $targetUser = null;
        }

        $this->validate([
            'user_name' => ['required', 'string', 'min:2', 'max:255'],
            'user_username' => [
                'required',
                'string',
                'min:3',
                'max:50',
                'alpha_dash',
                Rule::unique('users', 'username')->ignore($this->editingUserId),
            ],
            'user_email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->editingUserId),
            ],
            'user_role' => ['required', Rule::in(array_column(UserRole::cases(), 'value'))],
            'user_vendor_id' => [
                Rule::requiredIf($this->user_role === UserRole::VENDOR->value),
                'nullable',
                'exists:vendors,id',
            ],
            'user_password' => $this->editingUserId
                ? ['nullable', 'string', 'min:8', 'max:100']
                : ['required', 'string', 'min:8', 'max:100'],
            'user_is_active' => ['boolean'],
        ], [
            'user_name.required' => 'Nama lengkap akun wajib diisi.',
            'user_username.required' => 'Username wajib diisi.',
            'user_username.alpha_dash' => 'Username hanya boleh berisi huruf, angka, tanda hubung (-), atau garis bawah (_).',
            'user_username.unique' => 'Username ini sudah digunakan oleh akun lain.',
            'user_email.required' => 'Email wajib diisi.',
            'user_email.email' => 'Format alamat email tidak valid.',
            'user_email.unique' => 'Alamat email ini sudah digunakan oleh akun lain.',
            'user_vendor_id.required' => 'Akun dengan peran Vendor wajib ditautkan ke perusahaan vendor.',
            'user_password.required' => 'Kata sandi wajib diisi untuk akun baru.',
            'user_password.min' => 'Kata sandi minimal 8 karakter.',
        ]);

        DB::transaction(function () use ($targetUser): void {
            if ($targetUser instanceof User) {
                $oldValues = [
                    'name' => $targetUser->name,
                    'username' => $targetUser->username,
                    'email' => $targetUser->email,
                    'role' => $targetUser->role->value,
                    'vendor_id' => $targetUser->vendor_id,
                    'is_active' => $targetUser->is_active,
                ];

                $payload = [
                    'name' => trim($this->user_name),
                    'username' => $this->user_username,
                    'email' => $this->user_email,
                    'role' => UserRole::from($this->user_role),
                    'vendor_id' => $this->user_vendor_id,
                    'is_active' => $this->user_is_active,
                ];

                $passwordChanged = trim($this->user_password) !== '';
                if ($passwordChanged) {
                    $payload['password'] = $this->user_password;
                }

                $targetUser->update($payload);

                if ($targetUser->email_verified_at === null) {
                    $targetUser->forceFill(['email_verified_at' => now()])->save();
                }

                $newValues = [
                    'name' => $targetUser->name,
                    'username' => $targetUser->username,
                    'email' => $targetUser->email,
                    'role' => $targetUser->role->value,
                    'vendor_id' => $targetUser->vendor_id,
                    'is_active' => $targetUser->is_active,
                    'password_changed' => $passwordChanged,
                ];

                AuditLog::log('updated', $targetUser, $newValues, $oldValues);
                session()->flash('success', "Akun {$targetUser->name} ({$targetUser->username}) berhasil diperbarui.");
            } else {
                $user = User::create([
                    'name' => trim($this->user_name),
                    'username' => $this->user_username,
                    'email' => $this->user_email,
                    'password' => $this->user_password,
                    'role' => UserRole::from($this->user_role),
                    'vendor_id' => $this->user_vendor_id,
                    'is_active' => $this->user_is_active,
                ]);
                $user->forceFill(['email_verified_at' => now()])->save();

                AuditLog::log('created', $user, [
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'role' => $user->role->value,
                    'vendor_id' => $user->vendor_id,
                    'is_active' => $user->is_active,
                ]);
                session()->flash('success', "Akun baru {$user->name} ({$user->username}) berhasil dibuat.");
            }
        });

        $this->showUserModal = false;
    }

    public function toggleUserActive(User $user): void
    {
        Gate::authorize('toggleActive', $user);

        DB::transaction(function () use ($user): void {
            $oldActive = $user->is_active;
            $user->update(['is_active' => ! $user->is_active]);

            AuditLog::log('status_toggled', $user, ['is_active' => $user->is_active], ['is_active' => $oldActive]);
        });

        session()->flash('success', "Status akun {$user->name} diperbarui menjadi ".($user->fresh()?->is_active ? 'Aktif' : 'Nonaktif').'.');
    }

    public function render(): View
    {
        Gate::authorize('viewAny', Vendor::class);

        $isSuperAdmin = Auth::user()?->isSuperAdmin() ?? false;

        if ($this->tab === 'users') {
            Gate::authorize('viewAny', User::class);
        }

        $vendors = Vendor::query()
            ->with(['users' => fn ($q) => $q->orderBy('name')])
            ->when($this->search, function ($query) {
                $query->where(function ($q) {
                    $q->where('name', 'like', "%{$this->search}%")
                        ->orWhere('contact', 'like', "%{$this->search}%")
                        ->orWhere('address', 'like', "%{$this->search}%")
                        ->orWhereHas('users', function ($u) {
                            $u->where('name', 'like', "%{$this->search}%")
                                ->orWhere('username', 'like', "%{$this->search}%")
                                ->orWhere('email', 'like', "%{$this->search}%");
                        });
                });
            })
            ->when($this->status !== 'all', function ($query) {
                $query->where('is_active', $this->status === 'active');
            })
            ->withCount(['purchaseOrders'])
            ->latest()
            ->paginate(10, ['*'], 'vendorsPage');

        $users = $isSuperAdmin
            ? User::query()
                ->with('vendor')
                ->when($this->userSearch, function ($query) {
                    $query->where(function ($q) {
                        $q->where('name', 'like', "%{$this->userSearch}%")
                            ->orWhere('username', 'like', "%{$this->userSearch}%")
                            ->orWhere('email', 'like', "%{$this->userSearch}%")
                            ->orWhereHas('vendor', fn ($v) => $v->where('name', 'like', "%{$this->userSearch}%"));
                    });
                })
                ->when($this->userRole !== 'all', fn ($q) => $q->where('role', $this->userRole))
                ->when($this->userStatus !== 'all', fn ($q) => $q->where('is_active', $this->userStatus === 'active'))
                ->orderByRaw("CASE role WHEN 'superadmin' THEN 1 WHEN 'spv' THEN 2 ELSE 3 END")
                ->orderBy('name')
                ->paginate(10, ['*'], 'usersPage')
            : null;

        $allVendors = $isSuperAdmin
            ? Vendor::orderByDesc('is_active')->orderBy('name')->get(['id', 'name', 'is_active'])
            : collect();

        $totalVendorsCount = Vendor::count();
        $totalUsersCount = $isSuperAdmin ? User::count() : 0;

        return view('livewire.vendors.index', [
            'vendors' => $vendors,
            'users' => $users,
            'allVendors' => $allVendors,
            'isSuperAdmin' => $isSuperAdmin,
            'totalVendorsCount' => $totalVendorsCount,
            'totalUsersCount' => $totalUsersCount,
        ]);
    }
}
