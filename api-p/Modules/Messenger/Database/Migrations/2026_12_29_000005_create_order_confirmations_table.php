<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_confirmations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chat_referral_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel');
            $table->string('message_id');
            $table->text('message_text');
            $table->string('ad_id')->nullable(); // null = organic
            $table->dateTime('confirmed_at');
            $table->string('pixel_status')->default('pending');
            $table->dateTime('pixel_sent_at')->nullable();
            $table->string('pixel_fbtrace_id')->nullable();
            $table->text('pixel_error')->nullable();
            $table->timestamps();

            $table->unique(['channel', 'message_id']);
            $table->index(['pixel_status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_confirmations');
    }
};
