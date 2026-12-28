<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            // SQLite (tests locales): el enum es un CHECK; se deja como texto libre.
            Schema::table('users', fn (Blueprint $table) => $table->string('role')->default('MOZO')->change());

            return;
        }
        DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('ADMIN', 'GERENTE', 'CAJERO', 'MOZO', 'COCINA', 'SUPERVISOR', 'ENCARGADO') DEFAULT 'MOZO'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('ADMIN', 'CAJERO', 'MOZO', 'COCINA', 'SUPERVISOR', 'ENCARGADO') DEFAULT 'MOZO'");
    }
};
