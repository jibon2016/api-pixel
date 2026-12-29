<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('channel');
            $table->string('account_type');
            $table->unsignedBigInteger('account_id');
            $table->string('external_id'); // PSID
            $table->string('name')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->dateTime('fetched_at')->nullable();
            $table->timestamps();

            $table->unique(['account_type', 'account_id', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_contacts');
    }
};
