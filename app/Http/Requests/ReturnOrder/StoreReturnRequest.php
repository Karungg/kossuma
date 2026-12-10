<?php

namespace App\Http\Requests\ReturnOrder;

use App\Enums\ReturnOrder\ReturnReasonCategory;
use App\Enums\ReturnOrder\ReturnResolutionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reason_category' => ['required', 'string', Rule::in(ReturnReasonCategory::values())],
            'resolution_type' => ['required', 'string', Rule::in(ReturnResolutionType::values())],
            'customer_description' => ['required', 'string', 'min:10', 'max:1500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.order_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'evidence_files' => ['required', 'array', 'min:1', 'max:5'],
            'evidence_files.*' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,mp4,mov,webm', 'max:20480'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason_category.required' => 'Mohon pilih alasan pengajuan retur.',
            'reason_category.in' => 'Alasan retur yang dipilih tidak valid.',
            'resolution_type.required' => 'Mohon pilih solusi yang diharapkan.',
            'resolution_type.in' => 'Solusi pengembalian yang dipilih tidak valid.',
            'customer_description.required' => 'Mohon jelaskan kronologi kendala pada barang yang diterima.',
            'customer_description.min' => 'Penjelasan kendala minimal 10 karakter.',
            'items.required' => 'Pilih minimal 1 produk yang ingin diajukan retur.',
            'items.min' => 'Pilih minimal 1 produk yang ingin diajukan retur.',
            'evidence_files.required' => 'Mohon unggah minimal 1 bukti foto atau video.',
            'evidence_files.min' => 'Mohon unggah minimal 1 bukti foto atau video.',
            'evidence_files.max' => 'Maksimal 5 file bukti yang dapat diunggah.',
            'evidence_files.*.mimes' => 'Format bukti harus berupa foto (JPG, PNG, WebP) atau video (MP4, MOV, WebM).',
            'evidence_files.*.max' => 'Ukuran setiap file bukti maksimal 20 MB.',
        ];
    }
}
