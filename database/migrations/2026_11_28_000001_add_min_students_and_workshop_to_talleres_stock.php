<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workshops', function (Blueprint $table) {
            // Mínimo de alumnos que pide el docente para dictar el taller (campo fijo).
            $table->unsignedSmallInteger('min_students')->nullable()->after('capacity');
        });

        Schema::table('market_stock_movements', function (Blueprint $table) {
            // Consumos del espacio durante un taller: se sabe qué taller gastó qué.
            $table->foreignId('workshop_id')->nullable()->after('cycle_order_id')->constrained('workshops')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('market_stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('workshop_id');
        });
        Schema::table('workshops', function (Blueprint $table) {
            $table->dropColumn('min_students');
        });
    }
};
