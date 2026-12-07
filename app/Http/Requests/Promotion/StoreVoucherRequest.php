<?php

namespace App\Http\Requests\Promotion;

use App\Enums\Promotion\DiscountType;
use App\Enums\Promotion\VoucherTargetType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('Admin') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $code = is_string($this->input('code')) ? strtoupper(trim($this->input('code'))) : '';

        $this->merge([
            'code' => $code,
            'is_active' => $this->has('is_active') ? $this->boolean('is_active') : true,
            'min_purchase_amount' => $this->input('min_purchase_amount') === '' ? 0 : $this->input('min_purchase_amount'),
            'max_discount_amount' => $this->input('max_discount_amount') === '' ? null : $this->input('max_discount_amount'),
            'usage_limit' => $this->input('usage_limit') === '' ? null : $this->input('usage_limit'),
            'applicable_days' => is_array($this->input('applicable_days')) ? array_values($this->input('applicable_days')) : [],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxValue = $this->input('discount_type') === DiscountType::Percentage->value ? 100 : 100000000;

        return [
            'code' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('vouchers', 'code')],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:255'],
            'target_type' => ['required', Rule::enum(VoucherTargetType::class)],
            'discount_type' => ['required', Rule::enum(DiscountType::class)],
            'discount_value' => ['required', 'integer', 'min:1', "max:{$maxValue}"],
            'min_purchase_amount' => ['required', 'integer', 'min:0'],
            'max_discount_amount' => ['nullable', 'integer', 'min:100'],
            'applicable_days' => ['nullable', 'array'],
            'applicable_days.*' => ['string', Rule::in(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'])],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'per_user_limit' => ['required', 'integer', 'min:1', 'max:100'],
            'starts_at' => ['required', 'date'],
            'expires_at' => ['required', 'date', 'after:starts_at'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Kode voucher wajib diisi.',
            'code.regex' => 'Kode voucher hanya boleh huruf kapital, angka, tanda hubung, atau garis bawah.',
            'code.unique' => 'Kode voucher ini sudah terdaftar.',
            'name.required' => 'Nama voucher wajib diisi.',
            'discount_value.required' => 'Nilai potongan wajib diisi.',
            'discount_value.min' => 'Nilai potongan minimal 1.',
            'discount_value.max' => 'Nilai potongan melebihi batas yang diizinkan.',
            'per_user_limit.min' => 'Batas pemakaian per pelanggan minimal 1 kali.',
            'expires_at.after' => 'Tanggal kedaluwarsa harus setelah tanggal mulai.',
        ];
    }
}
