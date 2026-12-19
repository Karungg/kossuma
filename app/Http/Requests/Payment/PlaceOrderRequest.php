<?php

namespace App\Http\Requests\Payment;

use App\Enums\Payment\PaymentChannel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
        $shippingMethod = is_string($this->input('shipping_method'))
            ? strtolower(trim($this->input('shipping_method')))
            : '';
        $paymentChannel = is_string($this->input('payment_channel'))
            ? strtolower(trim($this->input('payment_channel')))
            : null;

        $this->merge([
            'voucher_code' => $voucherCode !== '' ? $voucherCode : null,
            'shipping_method' => $shippingMethod,
            'payment_channel' => $paymentChannel !== '' ? $paymentChannel : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'max:64'],
            'user_address_id' => ['nullable', 'integer', 'required_unless:shipping_method,pickup:store'],
            'shipping_method' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_]+:[a-z0-9_-]+$/'],
            'voucher_code' => ['nullable', 'string', 'max:40'],
            'payment_method' => ['required', 'string', 'in:online,cod'],
            'payment_channel' => ['nullable', 'string', Rule::in(array_column(PaymentChannel::cases(), 'value'))],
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
            'shipping_method.regex' => 'Metode pengiriman yang dipilih tidak tersedia.',
            'voucher_code.max' => 'Kode voucher maksimal 40 karakter.',
            'payment_method.required' => 'Pilih metode pembayaran terlebih dahulu.',
            'payment_method.in' => 'Metode pembayaran yang dipilih tidak tersedia.',
            'payment_channel.in' => 'Kanal pembayaran yang dipilih tidak tersedia.',
            'customer_note.max' => 'Catatan pesanan maksimal 500 karakter.',
        ];
    }
}
