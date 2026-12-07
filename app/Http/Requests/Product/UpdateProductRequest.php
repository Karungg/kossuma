<?php

namespace App\Http\Requests\Product;

use App\Models\Product\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $product = $this->route('product');

        return $product instanceof Product && ($this->user()?->hasRole('Admin') ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_preorder' => $this->boolean('is_preorder'),
            'is_best_seller' => $this->boolean('is_best_seller'),
            'is_active' => $this->has('is_active') ? $this->boolean('is_active') : true,
            'sku' => is_string($this->input('sku')) && trim($this->input('sku')) !== '' ? strtoupper(trim($this->input('sku'))) : null,
            'original_price' => $this->input('original_price') === '' ? null : $this->input('original_price'),
            'weight_grams' => $this->input('weight_grams') === '' ? null : $this->input('weight_grams'),
            'length_cm' => $this->input('length_cm') === '' || $this->input('length_cm') === null ? 10 : $this->input('length_cm'),
            'width_cm' => $this->input('width_cm') === '' || $this->input('width_cm') === null ? 10 : $this->input('width_cm'),
            'height_cm' => $this->input('height_cm') === '' || $this->input('height_cm') === null ? 10 : $this->input('height_cm'),
            'preorder_days' => $this->input('preorder_days') === '' ? null : $this->input('preorder_days'),
            'slug' => is_string($this->input('slug')) && trim($this->input('slug')) !== '' ? trim($this->input('slug')) : null,
        ]);
    }

    public function rules(): array
    {
        $product = $this->route('product');
        $productId = $product instanceof Product ? $product->id : null;

        return [
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:220', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('products', 'slug')->ignore($productId)],
            'sku' => ['nullable', 'string', 'max:64'],
            'description' => ['required', 'string', 'max:5000'],
            'price' => ['required', 'integer', 'min:100'],
            'original_price' => ['nullable', 'integer', 'gte:price'],
            'stock' => ['required', 'integer', 'min:0'],
            'unit_label' => ['nullable', 'string', 'max:100'],
            'weight_grams' => ['nullable', 'integer', 'min:1'],
            'length_cm' => ['required', 'integer', 'min:1', 'max:300'],
            'width_cm' => ['required', 'integer', 'min:1', 'max:300'],
            'height_cm' => ['required', 'integer', 'min:1', 'max:300'],
            'is_preorder' => ['boolean'],
            'preorder_days' => ['nullable', 'required_if:is_preorder,true', 'integer', 'min:1', 'max:60'],
            'is_best_seller' => ['boolean'],
            'is_active' => ['boolean'],
            'composition' => ['nullable', 'string', 'max:3000'],
            'cooking_instructions' => ['nullable', 'array'],
            'cooking_instructions.*' => ['nullable', 'string', 'max:300'],
            'specifications' => ['nullable', 'array'],
            'specifications.*.title' => ['nullable', 'string', 'max:100'],
            'specifications.*.value' => ['nullable', 'string', 'max:120'],
            'specifications.*.description' => ['nullable', 'string', 'max:250'],
            'images' => ['nullable', 'array', 'max:8'],
            'images.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'existing_image_ids' => ['nullable', 'array'],
            'existing_image_ids.*' => ['integer'],
            'removed_image_ids' => ['nullable', 'array'],
            'removed_image_ids.*' => ['integer'],
            'primary_image_key' => ['nullable', 'string', 'max:60'],
        ];
    }

    public function messages(): array
    {
        return [
            'category_id.required' => 'Kategori produk wajib dipilih.',
            'name.required' => 'Nama produk wajib diisi.',
            'slug.regex' => 'Format slug hanya boleh huruf kecil, angka, dan tanda hubung.',
            'slug.unique' => 'Slug produk sudah digunakan.',
            'description.required' => 'Deskripsi produk wajib diisi.',
            'price.required' => 'Harga jual wajib diisi.',
            'price.min' => 'Harga jual minimal Rp100.',
            'original_price.gte' => 'Harga coret harus lebih besar atau sama dengan harga jual.',
            'stock.required' => 'Stok produk wajib diisi.',
            'stock.min' => 'Stok tidak boleh kurang dari 0.',
            'preorder_days.required_if' => 'Estimasi hari pre-order wajib diisi.',
            'images.max' => 'Maksimal 8 foto dapat diunggah per produk.',
            'images.*.image' => 'File yang diunggah harus berupa gambar.',
            'images.*.mimes' => 'Format gambar harus JPG, PNG, atau WebP.',
            'images.*.max' => 'Ukuran setiap foto maksimal 2 MB.',
        ];
    }
}
