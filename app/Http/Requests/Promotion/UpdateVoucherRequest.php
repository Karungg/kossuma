<?php

namespace App\Http\Requests\Promotion;

use App\Models\Promotion\Voucher;
use Illuminate\Validation\Rule;

class UpdateVoucherRequest extends StoreVoucherRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $voucher = $this->route('voucher');
        $voucherId = $voucher instanceof Voucher ? $voucher->id : null;

        $rules['code'] = [
            'required',
            'string',
            'min:3',
            'max:40',
            'regex:/^[A-Z0-9_-]+$/',
            Rule::unique('vouchers', 'code')->ignore($voucherId),
        ];

        return $rules;
    }
}
