<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            // Уровень, на котором сайт сгенерирован (купленный)
            $table->string('tier', 16)->default('basic')->after('theme');
            $table->unsignedSmallInteger('regenerations_count')->default(0)->after('tier');
            // Пути к загруженным фото: {"master": "...", "works": ["..."]}
            $table->json('photos')->nullable()->after('regenerations_count');
            $table->dropColumn('is_premium');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->boolean('is_premium')->default(false);
            $table->dropColumn(['tier', 'regenerations_count', 'photos']);
        });
    }
};
