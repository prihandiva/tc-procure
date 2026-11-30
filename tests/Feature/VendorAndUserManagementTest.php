<?php

use App\Enums\UserRole;
use App\Livewire\Vendors\Index as VendorsIndex;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

test('public registration is disabled and login page renders cleanly without register link', function () {
    expect(Route::has('register'))->toBeFalse();

    $this->get('/register')->assertNotFound();

    $this->get(route('login'))
        ->assertOk()
        ->assertDontSee('Daftar Akun Baru');
});

test('superadmin can create vendor together with login account in one flow', function () {
    $superadmin = User::factory()->superadmin()->create();

    Livewire::actingAs($superadmin)
        ->test(VendorsIndex::class)
        ->call('create')
        ->set('name', 'CV Berkah Snack')
        ->set('contact', '081299998888')
        ->set('address', 'Jl. Merdeka No. 1')
        ->set('create_account', true)
        ->set('account_name', 'Budi Catering')
        ->set('account_username', 'BerkahSnack')
        ->set('account_email', 'Budi@BerkahSnack.test')
        ->set('account_password', 'Rahasia123')
        ->call('save')
        ->assertHasNoErrors();

    $vendor = Vendor::where('name', 'CV Berkah Snack')->first();
    expect($vendor)->not->toBeNull();

    $user = User::where('username', 'berkahsnack')->first();
    expect($user)->not->toBeNull()
        ->and($user->name)->toBe('Budi Catering')
        ->and($user->email)->toBe('budi@berkahsnack.test')
        ->and($user->role)->toBe(UserRole::VENDOR)
        ->and($user->vendor_id)->toBe($vendor->id)
        ->and($user->is_active)->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('Rahasia123', $user->password))->toBeTrue();

    // Log out superadmin before testing newly created vendor login
    $this->post(route('logout'));

    // Created vendor user can immediately log in using username
    $this->post(route('login.store'), [
        'email' => 'berkahsnack',
        'password' => 'Rahasia123',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

test('superadmin can create vendor without creating an immediate login account', function () {
    $superadmin = User::factory()->superadmin()->create();

    Livewire::actingAs($superadmin)
        ->test(VendorsIndex::class)
        ->call('create')
        ->set('name', 'CV Mandiri Jaya')
        ->set('create_account', false)
        ->call('save')
        ->assertHasNoErrors();

    $vendor = Vendor::where('name', 'CV Mandiri Jaya')->first();
    expect($vendor)->not->toBeNull()
        ->and($vendor->users()->count())->toBe(0);
});

test('superadmin can manage all users across tabs including adding pic and internal accounts', function () {
    $superadmin = User::factory()->superadmin()->create();
    $vendor = Vendor::factory()->create(['name' => 'CV Yulia Catering']);

    // 1. Add extra PIC account directly for a vendor
    Livewire::actingAs($superadmin)
        ->test(VendorsIndex::class)
        ->call('createUser', $vendor->id)
        ->set('user_name', 'PIC Keuangan Yulia')
        ->set('user_username', 'yulia_finance')
        ->set('user_email', 'finance@yulia.test')
        ->set('user_password', 'Password123')
        ->call('saveUser')
        ->assertHasNoErrors();

    $pic = User::where('username', 'yulia_finance')->first();
    expect($pic)->not->toBeNull()
        ->and($pic->role)->toBe(UserRole::VENDOR)
        ->and($pic->vendor_id)->toBe($vendor->id);

    // 2. Switch to users tab and create internal SPV account
    Livewire::actingAs($superadmin)
        ->test(VendorsIndex::class)
        ->call('switchTab', 'users')
        ->assertSet('tab', 'users')
        ->call('createUser')
        ->set('user_name', 'SPV Baru')
        ->set('user_username', 'spv_baru')
        ->set('user_email', 'spv_baru@tcprocure.test')
        ->set('user_role', UserRole::SPV->value)
        ->set('user_password', 'Password123')
        ->call('saveUser')
        ->assertHasNoErrors();

    $spvBaru = User::where('username', 'spv_baru')->first();
    expect($spvBaru)->not->toBeNull()
        ->and($spvBaru->role)->toBe(UserRole::SPV)
        ->and($spvBaru->vendor_id)->toBeNull();

    // 3. Edit & toggle active status of created user
    Livewire::actingAs($superadmin)
        ->test(VendorsIndex::class, ['tab' => 'users'])
        ->call('toggleUserActive', $spvBaru->id)
        ->assertHasNoErrors();

    expect($spvBaru->fresh()->is_active)->toBeFalse();

    // 4. Superadmin cannot deactivate or demote themselves
    Livewire::actingAs($superadmin)
        ->test(VendorsIndex::class, ['tab' => 'users'])
        ->call('editUser', $superadmin->id)
        ->set('user_is_active', false)
        ->call('saveUser')
        ->assertHasErrors(['user_is_active']);

    Livewire::actingAs($superadmin)
        ->test(VendorsIndex::class, ['tab' => 'users'])
        ->call('toggleUserActive', $superadmin->id)
        ->assertForbidden();
});

test('non-superadmin roles cannot create vendors or manage user accounts', function () {
    $spv = User::factory()->spv()->create();
    $vendor = Vendor::factory()->create();
    $vendorUser = User::factory()->vendor($vendor->id)->create();

    // SPV cannot switch to users tab, open users tab directly, or create/edit vendors & users
    $this->actingAs($spv)
        ->get(route('vendors.index', ['tab' => 'users']))
        ->assertForbidden();

    Livewire::actingAs($spv)
        ->test(VendorsIndex::class)
        ->call('switchTab', 'users')
        ->assertForbidden();

    Livewire::actingAs($spv)
        ->test(VendorsIndex::class)
        ->call('create')
        ->assertForbidden();

    Livewire::actingAs($spv)
        ->test(VendorsIndex::class)
        ->call('createUser', $vendor->id)
        ->assertForbidden();

    Livewire::actingAs($spv)
        ->test(VendorsIndex::class)
        ->call('toggleUserActive', $vendorUser->id)
        ->assertForbidden();

    // Vendor cannot access vendors.index at all
    $this->actingAs($vendorUser)
        ->get(route('vendors.index'))
        ->assertForbidden();
});
