<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->bigInteger('telegram_id')->unique()->nullable()->after('id');
            $table->string('username')->nullable()->after('telegram_id');
            $table->string('first_name')->nullable()->after('username');
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['telegram_id', 'username', 'first_name']);
            // email и password намеренно остаются nullable: у пользователей из Telegram их нет,
            // и возврат NOT NULL сломал бы откат на базе с такими пользователями.
        });
    }
};
