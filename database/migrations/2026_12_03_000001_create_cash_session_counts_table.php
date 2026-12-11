<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Arqueo por medio de pago: lo esperado, lo contado y el motivo de la diferencia. */
    public function up(): void
    {
        if (Schema::hasTable('cash_session_counts')) {
            return;
        }

        Schema::create('cash_session_counts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('restaurant_id')->index();
            $table->foreignId('cash_register_session_id')->constrained()->cascadeOnDelete();
            $table->string('payment_method', 30);
            $table->decimal('expected_amount', 12, 2)->default(0);
            $table->decimal('counted_amount', 12, 2)->default(0);
            $table->decimal('difference', 12, 2)->default(0);
            $table->string('reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['cash_register_session_id', 'payment_method'], 'cash_session_counts_unique_method');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_session_counts');
    }
};
