<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Route;

function createSecurityRoleUser(string $roleName, array $attributes = []): User
{
    $role = Role::firstOrCreate(['name' => $roleName]);
    $user = User::factory()->create($attributes);
    $user->assignRole($role);

    return $user;
}

test('admin routes return 404 to guests and customers when stealth_404 is enabled', function () {
    config()->set('admin.stealth_404', true);

    $this->get(route('admin.dashboard'))->assertNotFound();

    $customer = createSecurityRoleUser('Customer');

    $this->actingAs($customer)
        ->get(route('admin.dashboard'))
        ->assertNotFound();
});

test('admin routes redirect guests to login and return 403 to customers when stealth_404 is disabled', function () {
    config()->set('admin.stealth_404', false);

    $this->get(route('admin.dashboard'))->assertRedirect(route('login'));

    $customer = createSecurityRoleUser('Customer');

    $this->actingAs($customer)
        ->get(route('admin.dashboard'))
        ->assertForbidden();
});

test('admin without 2fa or passkey is redirected to security settings when require_two_factor is enabled', function () {
    config()->set('admin.require_two_factor', true);

    $adminWithoutTwoFactor = createSecurityRoleUser('Admin', [
        'two_factor_confirmed_at' => null,
    ]);

    $this->actingAs($adminWithoutTwoFactor)
        ->get(route('admin.dashboard'))
        ->assertRedirect(route('security.edit'))
        ->assertSessionHas('status', 'Aktifkan 2FA atau Passkey terlebih dahulu untuk mengakses panel admin.');

    $this->actingAs($adminWithoutTwoFactor)
        ->getJson(route('admin.dashboard'))
        ->assertForbidden()
        ->assertJsonPath('message', 'Aktifkan 2FA atau Passkey terlebih dahulu untuk mengakses panel admin.');
});

test('admin with confirmed 2fa can access admin dashboard when require_two_factor is enabled', function () {
    config()->set('admin.require_two_factor', true);

    $adminWithTwoFactor = createSecurityRoleUser('Admin', [
        'two_factor_confirmed_at' => now(),
    ]);

    $this->actingAs($adminWithTwoFactor)
        ->get(route('admin.dashboard'))
        ->assertOk();
});

test('admin route URIs use the configured admin path prefix', function () {
    $configuredPrefix = (string) config('admin.path_prefix');
    $dashboardRoute = Route::getRoutes()->getByName('admin.dashboard');

    expect($dashboardRoute)->not->toBeNull()
        ->and($dashboardRoute->uri())->toBe($configuredPrefix.'/dashboard');
});
