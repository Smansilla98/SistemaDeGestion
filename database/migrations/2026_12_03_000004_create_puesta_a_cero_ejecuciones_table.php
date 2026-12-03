<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de puestas a cero ejecutadas. Sirve para que restaurante:puesta-a-cero --una-vez
 * no vuelva a borrar un restaurante en cada arranque del contenedor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('puesta_a_cero_ejecuciones', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('restaurant_id')->index();
            $table->json('plan')->nullable();
            $table->timestamp('ejecutada_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('puesta_a_cero_ejecuciones');
    }
};
