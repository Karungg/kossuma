<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('return_requests', function (Blueprint $table) {
            $table->id();
            $table->string('return_number', 50)->unique();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason_category', 40);
            $table->string('resolution_type', 30);
            $table->string('status', 30)->index();
            $table->text('customer_description');
            $table->json('evidence_files');
            $table->text('admin_decision_notes')->nullable();
            $table->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('refund_amount')->default(0);
            $table->boolean('requires_return_shipment')->default(true);
            $table->string('return_courier_name', 100)->nullable();
            $table->string('return_tracking_number', 100)->nullable();
            $table->string('exchange_courier_name', 100)->nullable();
            $table->string('exchange_tracking_number', 100)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('shipped_back_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'status'], 'rr_order_status_idx');
            $table->index(['user_id', 'created_at'], 'rr_user_created_idx');
        });

        Schema::create('return_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_request_id')->constrained('return_requests')->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('product_name', 255);
            $table->unsignedBigInteger('unit_price');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('subtotal');
            $table->timestamps();

            $table->unique(['return_request_id', 'order_item_id'], 'rri_request_item_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_request_items');
        Schema::dropIfExists('return_requests');
    }
};
