<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();

            // Связь с пользователем
            $table->foreignId('user_id')->constrained()->onDelete('cascade');

            // Уникальный "красивый" URL для лендинга (например, "ivan-remont-abc12")
            $table->string('slug')->unique();

            // Сырые данные, которые ввел пользователь (JSON)
            // Храним как JSON, чтобы не плодить десятки колонок
            $table->json('raw_data');

            // Что сгенерировал ИИ (JSON): заголовки, тексты, услуги
            // nullable, потому что генерация происходит асинхронно
            $table->json('ai_content')->nullable();

            // Цветовая тема (midnight, sunset, forest, lavender, mono)
            $table->string('theme', 20)->default('midnight');

            // Порядок блоков на странице (JSON-массив, например ["hero-a","services","about","contacts"])
            $table->json('layout');

            // Оплачен ли премиум (удаление водяного знака)
            $table->boolean('is_premium')->default(false);

            $table->timestamps();

            // Индексы для быстрого поиска
            $table->index('user_id');
            $table->index('theme');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
