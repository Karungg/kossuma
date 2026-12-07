<?php

namespace App\Http\Controllers\OfficeSetting;

use App\Contracts\OfficeSetting\OfficeSettingServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\OfficeSetting\UpdateOfficeSettingRequest;
use App\Models\OfficeSetting\OfficeSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AdminOfficeSettingController extends Controller
{
    public function __construct(
        public readonly OfficeSettingServiceInterface $officeSettingService,
    ) {}

    public function edit(): Response
    {
        Gate::authorize('manage', OfficeSetting::class);

        return Inertia::render('admin/office-settings/index', [
            'officeSetting' => $this->officeSettingService->getFormatted(),
        ]);
    }

    public function update(UpdateOfficeSettingRequest $request): RedirectResponse
    {
        Gate::authorize('manage', OfficeSetting::class);

        $validated = $request->validated();

        $this->officeSettingService->update([
            'name' => (string) $validated['name'],
            'phone' => (string) $validated['phone'],
            'province_name' => (string) $validated['province_name'],
            'city_name' => (string) $validated['city_name'],
            'district_name' => (string) $validated['district_name'],
            'postal_code' => (string) $validated['postal_code'],
            'full_address' => (string) $validated['full_address'],
            'latitude' => (float) $validated['latitude'],
            'longitude' => (float) $validated['longitude'],
            'operating_hours' => isset($validated['operating_hours']) ? (string) $validated['operating_hours'] : null,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Pengaturan gerai dan titik jemput Head Office berhasil diperbarui.',
        ]);

        return to_route('admin.office-settings.edit');
    }
}
