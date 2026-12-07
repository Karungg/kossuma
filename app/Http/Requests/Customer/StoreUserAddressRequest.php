<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

class StoreUserAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:50'],
            'recipient_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{8,25}$/'],
            'province_name' => ['required', 'string', 'max:100'],
            'city_name' => ['required', 'string', 'max:100'],
            'district_name' => ['required', 'string', 'max:100'],
            'postal_code' => ['required', 'string', 'max:10', 'regex:/^[0-9]{4,10}$/'],
            'full_address' => ['required', 'string', 'min:8', 'max:500'],
            'courier_notes' => ['nullable', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'label.required' => 'Label alamat wajib diisi (misal: Rumah atau Kantor).',
            'recipient_name.required' => 'Nama penerima wajib diisi.',
            'phone.required' => 'Nomor HP penerima wajib diisi.',
            'phone.regex' => 'Format nomor HP penerima tidak valid.',
            'province_name.required' => 'Provinsi wajib diisi.',
            'city_name.required' => 'Kota atau Kabupaten wajib diisi.',
            'district_name.required' => 'Kecamatan wajib diisi.',
            'postal_code.required' => 'Kode pos wajib diisi.',
            'postal_code.regex' => 'Kode pos hanya boleh berisi 4 sampai 10 digit angka.',
            'full_address.required' => 'Alamat lengkap wajib diisi.',
            'full_address.min' => 'Mohon tulis alamat lengkap minimal 8 karakter.',
            'latitude.required' => 'Silakan tentukan titik lokasi pengiriman di peta terlebih dahulu.',
            'latitude.between' => 'Koordinat garis lintang tidak valid.',
            'longitude.required' => 'Silakan tentukan titik lokasi pengiriman di peta terlebih dahulu.',
            'longitude.between' => 'Koordinat garis bujur tidak valid.',
        ];
    }
}
