<?php

namespace App\Http\Requests\Chat;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SendAdminMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('Admin') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'hide_sender_name' => ['nullable', 'boolean'],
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

                if ($body === '' && ! $hasFile) {
                    $validator->errors()->add('body', 'Tulis pesan atau pilih foto terlebih dahulu.');
                }
            },
        ];
    }
}
