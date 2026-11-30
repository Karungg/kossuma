<?php

namespace App\Http\Requests\Chat;

use App\Models\Chat\ChatQuickReply;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateChatQuickReplyRequest extends FormRequest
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
            'audience' => ['required', 'string', Rule::in([ChatQuickReply::AUDIENCE_CUSTOMER, ChatQuickReply::AUDIENCE_ADMIN])],
            'label' => ['required', 'string', 'max:100'],
            'body' => ['required', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'audience.required' => 'Pilih target pengguna quick chat.',
            'label.required' => 'Judul singkat quick chat wajib diisi.',
            'body.required' => 'Isi pesan quick chat wajib diisi.',
        ];
    }
}
