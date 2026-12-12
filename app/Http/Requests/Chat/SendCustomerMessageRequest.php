<?php

namespace App\Http\Requests\Chat;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SendCustomerMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'attached_order_id' => ['nullable', 'integer', 'exists:orders,id'],
            'attached_product_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.max' => 'Pesan maksimal 2000 karakter.',
            'attachment.image' => 'Lampiran harus berupa file foto yang valid.',
            'attachment.mimes' => 'Format foto yang didukung adalah JPG, PNG, atau WEBP.',
            'attachment.max' => 'Ukuran foto maksimal 5 MB.',
            'attached_order_id.exists' => 'Pesanan yang dipilih tidak ditemukan.',
            'attached_product_id.integer' => 'Produk yang dipilih tidak valid.',
            'attached_product_id.min' => 'Produk yang dipilih tidak valid.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $body = trim((string) $this->input('body', ''));
                $hasFile = $this->hasFile('attachment');
                $hasOrder = $this->filled('attached_order_id');
                $hasProduct = $this->filled('attached_product_id');

                if ($body === '' && ! $hasFile && ! $hasOrder && ! $hasProduct) {
                    $validator->errors()->add('body', 'Tulis pesan, pilih foto, atau lampirkan pesanan/produk terlebih dahulu.');
                }
            },
        ];
    }
}
