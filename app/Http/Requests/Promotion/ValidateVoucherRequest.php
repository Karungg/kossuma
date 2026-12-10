<?php

namespace App\Http\Requests\Promotion;

use Illuminate\Foundation\Http\FormRequest;

class ValidateVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'voucher_code' => is_string($this->input('voucher_code')) ? strtoupper(trim($this->input('voucher_code'))) : '',
            'shipping_method' => is_string($this->input('shipping_method')) ? strtolower(trim($this->input('shipping_method'))) : '',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'voucher_code' => ['required', 'string', 'max:40'],
            'shipping_method' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_]+:[a-z0-9_-]+$/'],
            'user_address_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'voucher_code.required' => 'Masukkan kode voucher terlebih dahulu.',
            'shipping_method.regex' => 'Metode pengiriman tidak valid.',
        ];
    }
}
