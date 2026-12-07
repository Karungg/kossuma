<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_discounts', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 150);
            $table->string('slug', 170)->unique();
            $table->string('discount_type', 30);
            $table->unsignedBigInteger('discount_value');
            $table->unsignedBigInteger('max_discount_amount')->nullable();
            $table->json('applicable_days');
            $table->json('specific_dates')->nullable();
            $table->time('start_time')->default('00:00:00');
            $table->time('end_time')->default('23:59:59');
            $table->timestamp('starts_at')->index();
            $table->timestamp('ends_at')->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('scheduled_discount_product', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scheduled_discount_id')->constrained('scheduled_discounts')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->unsignedInteger('quota_limit')->nullable();
            $table->unsignedInteger('sold_count')->default(0);
            $table->timestamps();

            $table->unique(['scheduled_discount_id', 'product_id'], 'sdp_discount_product_unique');
        });

        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 150);
            $table->string('description', 255)->nullable();
            $table->string('target_type', 30);
            $table->string('discount_type', 30);
            $table->unsignedBigInteger('discount_value');
            $table->unsignedBigInteger('min_purchase_amount')->default(0);
            $table->unsignedBigInteger('max_discount_amount')->nullable();
            $table->json('applicable_days')->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->unsignedSmallInteger('per_user_limit')->default(1);
            $table->timestamp('starts_at')->index();
            $table->timestamp('expires_at')->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('voucher_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_id')->constrained('vouchers')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnDelete();
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->timestamp('used_at');
            $table->timestamp('restored_at')->nullable();
            $table->timestamps();

            $table->index(['voucher_id', 'user_id', 'restored_at'], 'voucher_usages_voucher_user_restored_idx');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('has_preorder')->default(false)->after('status');
            $table->date('estimated_dispatch_date')->nullable()->after('has_preorder');
            $table->foreignId('voucher_id')->nullable()->after('total_amount')->constrained('vouchers')->nullOnDelete();
            $table->string('voucher_code', 40)->nullable()->after('voucher_id');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('scheduled_discount_id')->nullable()->after('product_id')->constrained('scheduled_discounts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('scheduled_discount_id');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('voucher_id');
            $table->dropColumn(['has_preorder', 'estimated_dispatch_date', 'voucher_code']);
        });

        Schema::dropIfExists('voucher_usages');
        Schema::dropIfExists('vouchers');
        Schema::dropIfExists('scheduled_discount_product');
        Schema::dropIfExists('scheduled_discounts');
    }
};
