<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motor de campos personalizados (App\Services\Campos\CamposService).
 *
 * campo_definiciones: qué campos existen para cada entidad de una organización, y de qué nivel vienen
 *   (PLANTILLA = del tipo de negocio elegido; INSTALACION = agregado o ajustado por el cliente).
 * campo_valores: el valor de cada campo para cada registro (producto, cliente, etc.).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campo_definiciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->string('ambito', 16);
            $table->string('entidad', 40);
            $table->string('clave', 64);
            $table->string('etiqueta', 120);
            $table->string('tipo', 16);
            $table->json('reglas')->nullable();
            $table->json('opciones')->nullable();
            $table->json('visible_en')->nullable();
            $table->unsignedInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['restaurant_id', 'entidad', 'clave'], 'campo_definiciones_unica');
        });

        Schema::create('campo_valores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained('restaurants')->cascadeOnDelete();
            $table->string('entidad', 40);
            $table->unsignedBigInteger('registro_id');
            $table->string('clave', 64);
            $table->json('valor')->nullable();
            $table->timestamps();

            $table->unique(['restaurant_id', 'entidad', 'registro_id', 'clave'], 'campo_valores_unico');
            $table->index(['restaurant_id', 'entidad', 'clave'], 'campo_valores_busqueda');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campo_valores');
        Schema::dropIfExists('campo_definiciones');
    }
};
