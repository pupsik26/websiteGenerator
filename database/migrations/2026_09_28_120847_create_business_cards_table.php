<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_cards', function (Blueprint $table) {
            $table->id();

            // Связь с проектом (один проект = одна визитка)
            $table->foreignId('project_id')->constrained()->onDelete('cascade');

            // Пути к сгенерированным файлам
            $table->string('pdf_path');   // Например: "cards/123.pdf"
            $table->string('vcard_path'); // Например: "cards/123.vcf"

            $table->timestamps();

            $table->index('project_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_cards');
    }
};
