<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conur TV (radio): operadores, planilla de programas, horarios de emisión y disponibilidad.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('radio_operators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 40)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['restaurant_id', 'is_active']);
        });

        Schema::create('radio_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('host')->nullable();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->default(60);
            $table->unsignedTinyInteger('operators_needed')->default(1);
            $table->unsignedTinyInteger('weekday')->nullable();          // ISO: 1=lunes … 7=domingo
            $table->time('preferred_start')->nullable();
            $table->boolean('requires_studio')->default(true);           // ocupa el estudio del espacio
            $table->boolean('is_active')->default(true);
            $table->string('color', 9)->nullable();
            $table->timestamps();
            $table->index(['restaurant_id', 'is_active']);
        });

        Schema::create('radio_program_operator', function (Blueprint $table) {
            $table->foreignId('radio_program_id')->constrained('radio_programs')->cascadeOnDelete();
            $table->foreignId('radio_operator_id')->constrained('radio_operators')->cascadeOnDelete();
            $table->primary(['radio_program_id', 'radio_operator_id']);
        });

        Schema::create('radio_operator_availabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('radio_operator_id')->constrained('radio_operators')->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');                      // ISO 1–7
            $table->time('starts_at');
            $table->time('ends_at');
            $table->timestamps();
        });

        Schema::create('radio_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('radio_program_id')->constrained('radio_programs')->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->boolean('requires_studio')->default(true);
            $table->string('status', 20)->default('PROGRAMADO');         // PROGRAMADO | CANCELADO
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['restaurant_id', 'starts_at']);
        });

        Schema::create('radio_slot_operator', function (Blueprint $table) {
            $table->foreignId('radio_slot_id')->constrained('radio_slots')->cascadeOnDelete();
            $table->foreignId('radio_operator_id')->constrained('radio_operators')->cascadeOnDelete();
            $table->primary(['radio_slot_id', 'radio_operator_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('radio_slot_operator');
        Schema::dropIfExists('radio_slots');
        Schema::dropIfExists('radio_operator_availabilities');
        Schema::dropIfExists('radio_program_operator');
        Schema::dropIfExists('radio_programs');
        Schema::dropIfExists('radio_operators');
    }
};
