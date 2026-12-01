<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('idempotency_key', 64)->nullable()->after('user_id');
            $table->string('midtrans_order_id', 64)->nullable()->index()->after('payment_due_at');
            $table->string('midtrans_transaction_id', 100)->nullable()->index()->after('midtrans_order_id');
            $table->string('midtrans_snap_token', 255)->nullable()->after('midtrans_transaction_id');
            $table->string('midtrans_redirect_url', 500)->nullable()->after('midtrans_snap_token');
            $table->timestamp('stock_restored_at')->nullable()->after('cancelled_at');

            $table->unique(['user_id', 'idempotency_key'], 'orders_user_id_idempotency_key_unique');
        });

        Schema::create('payment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('attempt_number');
            $table->string('provider', 30)->default('midtrans_snap');
            $table->string('provider_order_id', 64)->unique();
            $table->string('provider_transaction_id', 100)->nullable()->index();
            $table->string('snap_token', 255)->nullable();
            $table->string('redirect_url', 500)->nullable();
            $table->unsignedBigInteger('gross_amount');
            $table->string('status', 30)->index();
            $table->string('payment_type', 50)->nullable();
            $table->string('provider_status', 40)->nullable();
            $table->string('fraud_status', 30)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['order_id', 'attempt_number'], 'payment_attempts_order_id_attempt_number_unique');
        });

        Schema::create('payment_webhook_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 30)->default('midtrans');
            $table->string('provider_order_id', 64)->nullable()->index();
            $table->string('provider_transaction_id', 100)->nullable()->index();
            $table->string('transaction_status', 40)->nullable();
            $table->string('fraud_status', 30)->nullable();
            $table->string('status_code', 10)->nullable();
            $table->boolean('signature_valid')->default(false);
            $table->string('processing_result', 40)->index();
            $table->json('payload');
            $table->timestamp('received_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_logs');
        Schema::dropIfExists('payment_attempts');

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique('orders_user_id_idempotency_key_unique');
            $table->dropIndex(['midtrans_order_id']);
            $table->dropIndex(['midtrans_transaction_id']);
            $table->dropColumn([
                'idempotency_key',
                'midtrans_order_id',
                'midtrans_transaction_id',
                'midtrans_snap_token',
                'midtrans_redirect_url',
                'stock_restored_at',
            ]);
        });
    }
};
