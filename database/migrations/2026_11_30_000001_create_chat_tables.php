<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('customer_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('last_message_preview', 255)->nullable();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->unsignedInteger('customer_unread_count')->default(0);
            $table->unsignedInteger('admin_unread_count')->default(0);
            $table->timestamps();
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignUuid('sender_id')->constrained('users')->cascadeOnDelete();
            $table->string('sender_role', 20)->index();
            $table->boolean('hide_sender_name')->default(false);
            $table->text('body')->nullable();
            $table->string('attachment_path', 255)->nullable();
            $table->foreignId('attached_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('attached_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'id']);
        });

        Schema::create('chat_quick_replies', function (Blueprint $table) {
            $table->id();
            $table->string('audience', 20)->index();
            $table->string('label', 100);
            $table->text('body');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_quick_replies');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
    }
};
