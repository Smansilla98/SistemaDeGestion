<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campos de la planilla de agenda del espacio (la que se usa en Excel): franja, responsable, sonidista,
 * armado del salón, entrada, flyer, contacto y si la fecha está a confirmar.
 */
return new class extends Migration
{
    private const COLUMNAS = ['to_confirm', 'time_slot', 'responsible', 'sound_tech', 'room_setup', 'entry', 'flyer', 'contact_info'];

    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            if (! Schema::hasColumn('events', 'to_confirm')) {
                $table->boolean('to_confirm')->default(false)->after('status');
                $table->string('time_slot', 20)->nullable()->after('time');      // DÍA / TARDE | NOCHE | TRASNOCHE
                $table->string('responsible', 150)->nullable();
                $table->string('sound_tech', 80)->nullable();
                $table->string('room_setup', 40)->nullable();                     // Normal | Afuera | Sin Mesas | Ampliado
                $table->string('entry', 120)->nullable();                         // si, a la gorra, $ 5000…
                $table->string('flyer', 255)->nullable();
                $table->string('contact_info', 255)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(self::COLUMNAS);
        });
    }
};
