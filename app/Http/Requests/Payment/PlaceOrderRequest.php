<?php

namespace App\Http\Requests\Payment;

use Illuminate\Foundation\Http\FormRequest;

class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $voucherCode = is_string($this->input('voucher_code'))
            ? strtoupper(trim($this->input('voucher_code')))
            : null;

        $this->merge([
            'voucher_code' => $voucherCode !== '' ? $voucherCode : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'max:64'],
            'user_address_id' => ['nullable', 'integer', 'required_unless:shipping_method,pickup'],
            'shipping_method' => ['required', 'string', 'in:sameday,instant,pickup'],
            'voucher_code' => ['nullable', 'string', 'max:40'],
            'payment_method' => ['required', 'string', 'in:online,cod'],
            'customer_note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'idempotency_key.required' => 'Kunci transaksi tidak valid. Silakan muat ulang halaman checkout.',
            'user_address_id.required_unless' => 'Pilih alamat pengiriman terlebih dahulu sebelum melanjutkan.',
            'shipping_method.required' => 'Pilih metode pengiriman terlebih dahulu.',
            'shipping_method.in' => 'Metode pengiriman yang dipilih tidak tersedia.',
            'voucher_code.max' => 'Kode voucher maksimal 40 karakter.',
            'payment_method.required' => 'Pilih metode pembayaran terlebih dahulu.',
            'payment_method.in' => 'Metode pembayaran yang dipilih tidak tersedia.',
            'customer_note.max' => 'Catatan pesanan maksimal 500 karakter.',
        ];
    }
}
