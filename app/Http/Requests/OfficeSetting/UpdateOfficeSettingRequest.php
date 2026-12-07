<?php

namespace App\Http\Requests\OfficeSetting;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOfficeSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->hasRole('Admin');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{8,25}$/'],
            'province_name' => ['required', 'string', 'max:100'],
            'city_name' => ['required', 'string', 'max:100'],
            'district_name' => ['required', 'string', 'max:100'],
            'postal_code' => ['required', 'string', 'max:10', 'regex:/^[0-9]{4,10}$/'],
            'full_address' => ['required', 'string', 'min:8', 'max:500'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'operating_hours' => ['nullable', 'string', 'max:150'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama gerai atau kantor pusat wajib diisi.',
            'phone.required' => 'Nomor kontak gerai wajib diisi.',
            'phone.regex' => 'Format nomor kontak gerai tidak valid.',
            'province_name.required' => 'Provinsi lokasi gerai wajib diisi.',
            'city_name.required' => 'Kota atau Kabupaten lokasi gerai wajib diisi.',
            'district_name.required' => 'Kecamatan lokasi gerai wajib diisi.',
            'postal_code.required' => 'Kode pos wajib diisi.',
            'postal_code.regex' => 'Kode pos hanya boleh berisi 4 sampai 10 digit angka.',
            'full_address.required' => 'Alamat lengkap titik jemput wajib diisi.',
            'full_address.min' => 'Mohon tulis alamat lengkap minimal 8 karakter.',
            'latitude.required' => 'Titik koordinat lintang (latitude) wajib ditentukan di peta.',
            'latitude.between' => 'Nilai garis lintang harus berada di antara -90 dan 90.',
            'longitude.required' => 'Titik koordinat bujur (longitude) wajib ditentukan di peta.',
            'longitude.between' => 'Nilai garis bujur harus berada di antara -180 dan 180.',
        ];
    }
}
