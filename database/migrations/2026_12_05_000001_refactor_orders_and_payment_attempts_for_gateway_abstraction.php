<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('payment_provider', 30)->nullable()->index()->after('payment_method');
            $table->string('payment_reference', 64)->nullable()->index()->after('payment_due_at');
            $table->string('provider_transaction_id', 100)->nullable()->index()->after('payment_reference');
            $table->string('payment_redirect_url', 500)->nullable()->after('provider_transaction_id');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex(['midtrans_order_id']);
            $table->dropIndex(['midtrans_transaction_id']);
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn([
                'midtrans_order_id',
                'midtrans_transaction_id',
                'midtrans_snap_token',
                'midtrans_redirect_url',
            ]);
        });

        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->renameColumn('snap_token', 'client_token');
        });

        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->string('provider', 30)->default('midtrans')->change();
        });
    }

    public function down(): void
    {
        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->string('provider', 30)->default('midtrans_snap')->change();
        });

        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->renameColumn('client_token', 'snap_token');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->string('midtrans_order_id', 64)->nullable()->index()->after('payment_due_at');
            $table->string('midtrans_transaction_id', 100)->nullable()->index()->after('midtrans_order_id');
            $table->string('midtrans_snap_token', 255)->nullable()->after('midtrans_transaction_id');
            $table->string('midtrans_redirect_url', 500)->nullable()->after('midtrans_snap_token');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex(['payment_provider']);
            $table->dropIndex(['payment_reference']);
            $table->dropIndex(['provider_transaction_id']);
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn([
                'payment_provider',
                'payment_reference',
                'provider_transaction_id',
                'payment_redirect_url',
            ]);
        });
    }
};
