<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            // stars | ...
            $table->string('provider', 32);
            // Для Stars это telegram_payment_charge_id; по нему платёж идемпотентен
            $table->string('provider_payment_id')->unique();
            $table->string('tier', 16);
            $table->unsignedInteger('amount');
            $table->string('currency', 8);
            $table->boolean('is_recurring')->default(false);
            $table->timestamp('paid_at');
            $table->json('raw')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
