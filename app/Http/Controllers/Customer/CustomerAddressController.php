<?php

namespace App\Http\Controllers\Customer;

use App\Contracts\Customer\CustomerAddressServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreUserAddressRequest;
use App\Http\Requests\Customer\UpdateUserAddressRequest;
use App\Models\User;
use App\Models\UserAddress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class CustomerAddressController extends Controller
{
    public function __construct(
        public readonly CustomerAddressServiceInterface $addressService,
    ) {}

    public function store(StoreUserAddressRequest $request): RedirectResponse
    {
        $user = $this->requireUser($request);
        $validated = $request->validated();

        $this->addressService->create($user, [
            'label' => (string) $validated['label'],
            'recipient_name' => (string) $validated['recipient_name'],
            'phone' => (string) $validated['phone'],
            'province_name' => (string) $validated['province_name'],
            'city_name' => (string) $validated['city_name'],
            'district_name' => (string) $validated['district_name'],
            'postal_code' => (string) $validated['postal_code'],
            'full_address' => (string) $validated['full_address'],
            'courier_notes' => isset($validated['courier_notes']) ? (string) $validated['courier_notes'] : null,
            'latitude' => (float) $validated['latitude'],
            'longitude' => (float) $validated['longitude'],
            'is_default' => (bool) ($validated['is_default'] ?? false),
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Alamat pengiriman baru berhasil ditambahkan.',
        ]);

        return to_route('customer.settings.index', ['tab' => 'addresses']);
    }

    public function update(UpdateUserAddressRequest $request, UserAddress $address): RedirectResponse
    {
        $user = $this->requireUser($request);
        Gate::forUser($user)->authorize('update', $address);

        $validated = $request->validated();

        $this->addressService->update($user, $address, [
            'label' => (string) $validated['label'],
            'recipient_name' => (string) $validated['recipient_name'],
            'phone' => (string) $validated['phone'],
            'province_name' => (string) $validated['province_name'],
            'city_name' => (string) $validated['city_name'],
            'district_name' => (string) $validated['district_name'],
            'postal_code' => (string) $validated['postal_code'],
            'full_address' => (string) $validated['full_address'],
            'courier_notes' => isset($validated['courier_notes']) ? (string) $validated['courier_notes'] : null,
            'latitude' => (float) $validated['latitude'],
            'longitude' => (float) $validated['longitude'],
            'is_default' => (bool) ($validated['is_default'] ?? $address->is_default),
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Alamat pengiriman berhasil diperbarui.',
        ]);

        return to_route('customer.settings.index', ['tab' => 'addresses']);
    }

    public function setDefault(Request $request, UserAddress $address): RedirectResponse
    {
        $user = $this->requireUser($request);
        Gate::forUser($user)->authorize('setDefault', $address);

        $this->addressService->setDefault($user, $address);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Alamat \"{$address->label}\" ditetapkan sebagai alamat utama.",
        ]);

        return to_route('customer.settings.index', ['tab' => 'addresses']);
    }

    public function destroy(Request $request, UserAddress $address): RedirectResponse
    {
        $user = $this->requireUser($request);
        Gate::forUser($user)->authorize('delete', $address);

        $this->addressService->delete($user, $address);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Alamat pengiriman berhasil dihapus.',
        ]);

        return to_route('customer.settings.index', ['tab' => 'addresses']);
    }

    private function requireUser(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }
}
