<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            // Ключ дизайн-пресета из config/design_presets.php (только тариф Pro с выбором «ИИ подберёт»)
            $table->string('design_preset', 40)->nullable()->after('theme');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('design_preset');
        });
    }
};
