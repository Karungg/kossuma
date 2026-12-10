<?php

namespace App\Http\Requests\ReturnOrder;

use Illuminate\Foundation\Http\FormRequest;

class SubmitReturnShipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'return_courier_name' => ['required', 'string', 'min:2', 'max:100'],
            'return_tracking_number' => ['required', 'string', 'min:4', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'return_courier_name.required' => 'Nama ekspedisi pengiriman balik wajib diisi.',
            'return_tracking_number.required' => 'Nomor resi pengiriman balik wajib diisi.',
            'return_tracking_number.min' => 'Nomor resi minimal 4 karakter.',
        ];
    }
}
