<?php

namespace App\Http\Requests\ReturnOrder;

use Illuminate\Foundation\Http\FormRequest;

class ApproveReturnRequest extends FormRequest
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
            'requires_return_shipment' => ['required', 'boolean'],
            'refund_amount' => ['nullable', 'integer', 'min:0'],
            'admin_decision_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
