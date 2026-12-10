<?php

namespace App\Http\Requests\ReturnOrder;

use Illuminate\Foundation\Http\FormRequest;

class ResolveReturnRequest extends FormRequest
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
            'refund_amount' => ['nullable', 'integer', 'min:1'],
            'exchange_courier_name' => ['nullable', 'string', 'max:100'],
            'exchange_tracking_number' => ['nullable', 'string', 'max:100'],
            'admin_decision_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
