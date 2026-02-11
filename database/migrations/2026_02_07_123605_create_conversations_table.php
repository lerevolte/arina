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
            $table->uuid('uuid')->unique();
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_chat_id')->nullable(); // ID чата во внешней системе
            $table->string('client_name')->nullable();
            $table->string('client_email')->nullable();
            $table->json('client_meta')->nullable();
            $table->enum('status', ['active', 'closed', 'operator'])->default('active');
            $table->foreignId('operator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['bot_id', 'external_chat_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};