<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Conur TV: operadores con cuenta en la app, disparadores de aviso por emisión, configuración del local
 * y bandeja de avisos (app + WhatsApp).
 */
return new class extends Migration
{
    private const ROLES = ['SUPERADMIN', 'ADMIN', 'GERENTE', 'CAJERO', 'MOZO', 'COCINA', 'SUPERVISOR', 'ENCARGADO',
        'COORDINADOR', 'PROFESOR', 'ALUMNO', 'EMPRENDEDOR', 'ARTISTA', 'MARKETING', 'INVENTARIO', 'OPERADOR_RADIO'];

    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            $this->setEnum(self::ROLES);
        }

        Schema::table('radio_operators', function (Blueprint $table) {
            if (! Schema::hasColumn('radio_operators', 'user_id')) {
                $table->foreignId('user_id')->nullable()->unique()->after('restaurant_id')->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('radio_slots', function (Blueprint $table) {
            if (! Schema::hasColumn('radio_slots', 'triggers')) {
                // Disparadores precargados al crear la emisión: [disparador => [canales]]. Null = usar la configuración del local.
                $table->json('triggers')->nullable()->after('notes');
            }
        });

        if (! Schema::hasTable('radio_settings')) {
            Schema::create('radio_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('restaurant_id')->unique()->constrained()->cascadeOnDelete();
                $table->json('triggers');
                $table->foreignId('general_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('radio_notifications')) {
            Schema::create('radio_notifications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('radio_slot_id')->nullable()->constrained()->cascadeOnDelete();
                $table->foreignId('radio_operator_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('trigger', 40);
                $table->string('channel', 20);            // app | whatsapp
                $table->string('title', 200);
                $table->text('message');
                $table->string('url', 500)->nullable();
                $table->string('whatsapp_url', 1000)->nullable();
                $table->string('status', 20)->default('PENDIENTE'); // PENDIENTE | ENVIADA | FALLIDA
                $table->string('dedupe_key', 191)->unique();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'read_at']);
                $table->index(['restaurant_id', 'channel', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('radio_notifications');
        Schema::dropIfExists('radio_settings');

        Schema::table('radio_slots', function (Blueprint $table) {
            if (Schema::hasColumn('radio_slots', 'triggers')) {
                $table->dropColumn('triggers');
            }
        });
        Schema::table('radio_operators', function (Blueprint $table) {
            if (Schema::hasColumn('radio_operators', 'user_id')) {
                $table->dropConstrainedForeignId('user_id');
            }
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            $this->setEnum(array_values(array_diff(self::ROLES, ['OPERADOR_RADIO'])));
        }
    }

    private function setEnum(array $roles): void
    {
        $list = implode(', ', array_map(fn (string $r) => "'{$r}'", $roles));
        DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM({$list}) DEFAULT 'MOZO'");
    }
};
