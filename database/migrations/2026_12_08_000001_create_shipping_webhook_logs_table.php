<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_webhook_logs', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 40)->index();
            $table->string('booking_id', 100)->nullable()->index();
            $table->string('tracking_number', 100)->nullable()->index();
            $table->string('event_status', 60)->nullable();
            $table->boolean('signature_valid')->default(false);
            $table->string('processing_result', 60);
            $table->json('payload');
            $table->timestamp('received_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_webhook_logs');
    }
};
