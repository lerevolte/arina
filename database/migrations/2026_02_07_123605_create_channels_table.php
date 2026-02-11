<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['web', 'telegram', 'bitrix24', 'amocrm']);
            $table->json('credentials')->nullable(); // токены, ключи канала
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['bot_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channels');
    }
};