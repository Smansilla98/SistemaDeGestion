<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Overrides del perfil de instalación editables desde el panel de superadmin (ver App\Support\InstallationSettings).
 * Una fila por campo: el valor va en JSON.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ajustes_instalacion', function (Blueprint $table) {
            $table->id();
            $table->string('campo', 64)->unique();
            $table->json('valor');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ajustes_instalacion');
    }
};
