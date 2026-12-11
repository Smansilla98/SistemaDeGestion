<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cada salida/ingreso manual registra el medio con el que se movió el dinero
     * (mismos medios que los cobros). Los movimientos existentes eran en efectivo.
     */
    public function up(): void
    {
        if (Schema::hasColumn('cash_movements', 'payment_method')) {
            return;
        }

        Schema::table('cash_movements', function (Blueprint $table) {
            $table->string('payment_method', 20)->default('EFECTIVO')->after('reference');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('cash_movements', 'payment_method')) {
            return;
        }

        Schema::table('cash_movements', function (Blueprint $table) {
            $table->dropColumn('payment_method');
        });
    }
};
