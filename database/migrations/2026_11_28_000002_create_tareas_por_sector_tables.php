<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('areas_trabajo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('nombre', 80);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->unique(['restaurant_id', 'nombre']);
        });

        Schema::create('area_responsables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('area_trabajo_id')->constrained('areas_trabajo')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unique(['area_trabajo_id', 'user_id']);
        });

        Schema::create('tareas_plantilla', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('area_trabajo_id')->constrained('areas_trabajo')->cascadeOnDelete();
            $table->string('titulo', 160);
            // Días ISO (1 = lunes … 7 = domingo). Null = todos los días.
            $table->json('dias')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('tareas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('area_trabajo_id')->constrained('areas_trabajo')->cascadeOnDelete();
            $table->foreignId('tarea_plantilla_id')->nullable()->constrained('tareas_plantilla')->nullOnDelete();
            $table->foreignId('event_id')->nullable()->constrained('events')->nullOnDelete();
            $table->string('titulo', 160);
            $table->date('fecha');
            $table->string('estado', 16)->default('PENDIENTE'); // PENDIENTE | HECHA | NO_HECHA
            $table->text('motivo')->nullable();
            $table->foreignId('resuelta_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resuelta_at')->nullable();
            $table->foreignId('creada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['restaurant_id', 'fecha']);
            $table->unique(['tarea_plantilla_id', 'fecha']);
        });

        // Historial: sólo se agregan filas, nunca se editan ni se borran.
        Schema::create('tarea_eventos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tarea_id')->constrained('tareas')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('accion', 24); // CREADA | HECHA | NO_HECHA | REABIERTA
            $table->text('detalle')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tarea_eventos');
        Schema::dropIfExists('tareas');
        Schema::dropIfExists('tareas_plantilla');
        Schema::dropIfExists('area_responsables');
        Schema::dropIfExists('areas_trabajo');
    }
};
