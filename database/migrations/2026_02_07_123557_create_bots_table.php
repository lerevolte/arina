<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bots', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('system_prompt')->nullable();
            $table->text('welcome_message')->nullable();
            $table->string('model')->default('gpt-4.1-mini');
            $table->float('temperature')->default(0.7);
            $table->integer('max_tokens')->default(2048);
            $table->boolean('is_active')->default(true);
            $table->json('settings')->nullable(); // доп. настройки
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bots');
    }
};