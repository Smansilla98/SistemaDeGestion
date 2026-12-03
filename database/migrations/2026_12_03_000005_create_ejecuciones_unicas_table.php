<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de comandos de una sola vez por restaurante (ej. conteo inicial de stock).
 * Evita que un reinicio del contenedor vuelva a pisar el stock ya vendido.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ejecuciones_unicas', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 100);
            $table->unsignedBigInteger('restaurant_id');
            $table->timestamp('ejecutada_at')->useCurrent();

            $table->unique(['clave', 'restaurant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ejecuciones_unicas');
    }
};
