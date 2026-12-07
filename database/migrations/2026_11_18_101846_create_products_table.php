<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->string('name', 200);
            $table->string('slug', 220)->unique();
            $table->string('sku', 64)->nullable()->index();
            $table->text('description');
            $table->unsignedInteger('stock')->default(0)->index();
            $table->unsignedBigInteger('price')->index();
            $table->unsignedBigInteger('original_price')->nullable();
            $table->string('unit_label', 100)->nullable();
            $table->unsignedInteger('weight_grams')->nullable();
            $table->unsignedSmallInteger('length_cm')->default(10);
            $table->unsignedSmallInteger('width_cm')->default(10);
            $table->unsignedSmallInteger('height_cm')->default(10);
            $table->boolean('is_preorder')->default(false)->index();
            $table->unsignedSmallInteger('preorder_days')->nullable();
            $table->boolean('is_best_seller')->default(false)->index();
            $table->text('composition')->nullable();
            $table->json('cooking_instructions')->nullable();
            $table->json('specifications')->nullable();
            $table->unsignedInteger('sold_count')->default(0)->index();
            $table->unsignedBigInteger('views_count')->default(0);
            $table->decimal('rating_avg', 3, 2)->default(0)->index();
            $table->unsignedInteger('reviews_count')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
