<?php

namespace App\Http\Requests\Promotion;

use App\Enums\Promotion\DiscountType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreScheduledDiscountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('Admin') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_active' => $this->has('is_active') ? $this->boolean('is_active') : true,
            'max_discount_amount' => $this->input('max_discount_amount') === '' ? null : $this->input('max_discount_amount'),
            'applicable_days' => is_array($this->input('applicable_days')) ? array_values($this->input('applicable_days')) : [],
            'specific_dates' => is_array($this->input('specific_dates')) ? array_values(array_filter($this->input('specific_dates'))) : [],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxValue = $this->input('discount_type') === DiscountType::Percentage->value ? 99 : 100000000;

        return [
            'name' => ['required', 'string', 'max:150'],
            'discount_type' => ['required', Rule::enum(DiscountType::class)],
            'discount_value' => ['required', 'integer', 'min:1', "max:{$maxValue}"],
            'max_discount_amount' => ['nullable', 'integer', 'min:100'],
            'applicable_days' => ['array'],
            'applicable_days.*' => ['string', Rule::in(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'])],
            'specific_dates' => ['nullable', 'array'],
            'specific_dates.*' => ['date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after_or_equal:start_time'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'is_active' => ['boolean'],
            'products' => ['required', 'array', 'min:1'],
            'products.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'products.*.quota_limit' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama kampanye promo wajib diisi.',
            'discount_type.required' => 'Jenis potongan wajib dipilih.',
            'discount_value.required' => 'Nilai potongan wajib diisi.',
            'discount_value.min' => 'Nilai potongan minimal 1.',
            'discount_value.max' => 'Nilai potongan melebihi batas yang diizinkan.',
            'start_time.required' => 'Jam mulai wajib diisi.',
            'end_time.after_or_equal' => 'Jam selesai harus sama atau setelah jam mulai.',
            'starts_at.required' => 'Tanggal mulai periode wajib diisi.',
            'ends_at.after' => 'Tanggal berakhir harus setelah tanggal mulai.',
            'products.required' => 'Pilih minimal satu produk untuk promo ini.',
            'products.min' => 'Pilih minimal satu produk untuk promo ini.',
        ];
    }
}
