<?php

namespace App\Http\Requests\ReturnOrder;

use Illuminate\Foundation\Http\FormRequest;

class RejectReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('Admin') ?? false;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'admin_decision_notes' => ['required', 'string', 'min:10', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'admin_decision_notes.required' => 'Alasan penolakan retur wajib diisi.',
            'admin_decision_notes.min' => 'Alasan penolakan minimal 10 karakter agar jelas bagi pembeli.',
        ];
    }
}
