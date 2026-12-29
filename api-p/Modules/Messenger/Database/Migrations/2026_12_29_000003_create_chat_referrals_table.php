<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_contact_id')->constrained()->cascadeOnDelete();
            $table->string('ad_id');
            $table->text('ad_title')->nullable();
            $table->string('source');
            $table->text('ref')->nullable();
            $table->dateTime('received_at');
            $table->timestamps();

            $table->unique(['chat_contact_id', 'ad_id', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_referrals');
    }
};
