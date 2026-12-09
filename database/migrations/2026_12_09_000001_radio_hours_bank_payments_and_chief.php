<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Conur TV: banco de horas por operador, pagos con comprobante y rol Jefe de operadores.
 */
return new class extends Migration
{
    private const ROLES = ['SUPERADMIN', 'ADMIN', 'GERENTE', 'CAJERO', 'MOZO', 'COCINA', 'SUPERVISOR', 'ENCARGADO',
        'COORDINADOR', 'PROFESOR', 'ALUMNO', 'EMPRENDEDOR', 'ARTISTA', 'MARKETING', 'INVENTARIO', 'OPERADOR_RADIO', 'JEFE_OPERADORES'];

    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            $this->setEnum(self::ROLES);
        }

        Schema::table('radio_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('radio_settings', 'hourly_rate')) {
                $table->decimal('hourly_rate', 12, 2)->nullable()->after('general_user_id');
            }
        });

        Schema::table('radio_operators', function (Blueprint $table) {
            if (! Schema::hasColumn('radio_operators', 'hourly_rate')) {
                // Tarifa propia del operador; null = la del local.
                $table->decimal('hourly_rate', 12, 2)->nullable()->after('notes');
            }
        });

        Schema::create('radio_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');                               // número de comprobante interno, correlativo por local
            $table->string('direction', 10)->default('EGRESO');              // EGRESO (pagamos) | INGRESO (cobramos)
            $table->string('kind', 20)->default('LIQUIDACION');              // LIQUIDACION (banco de horas) | OTRO
            $table->foreignId('radio_operator_id')->nullable()->constrained('radio_operators')->nullOnDelete();
            $table->foreignId('radio_program_id')->nullable()->constrained('radio_programs')->nullOnDelete();
            $table->foreignId('radio_slot_id')->nullable()->constrained('radio_slots')->nullOnDelete();
            $table->string('period', 7)->nullable();                         // AAAA-MM liquidado
            $table->string('concept', 200);
            $table->unsignedInteger('minutes')->default(0);
            $table->decimal('amount', 12, 2);
            $table->date('paid_at');
            $table->string('method', 40)->nullable();
            $table->string('reference', 120)->nullable();
            $table->string('receipt_path', 500)->nullable();
            $table->string('receipt_name', 255)->nullable();
            $table->string('receipt_mime', 120)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['restaurant_id', 'number']);
            $table->index(['restaurant_id', 'paid_at']);
        });

        Schema::create('radio_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('radio_operator_id')->constrained('radio_operators')->cascadeOnDelete();
            $table->foreignId('radio_slot_id')->nullable()->constrained('radio_slots')->nullOnDelete();
            $table->foreignId('radio_program_id')->nullable()->constrained('radio_programs')->nullOnDelete();
            $table->foreignId('radio_payment_id')->nullable()->constrained('radio_payments')->nullOnDelete();
            $table->date('date');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->unsignedInteger('minutes');
            $table->string('task', 30);                                      // VIDEO | HORA_INTERMEDIA | FERIADO | OTRA
            $table->decimal('rate', 12, 2);                                  // tarifa por hora aplicada
            $table->decimal('amount', 12, 2);
            $table->boolean('from_grid')->default(false);                    // traída de la grilla (se resincroniza si no está pagada)
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['radio_slot_id', 'radio_operator_id']);
            $table->index(['restaurant_id', 'date']);
            $table->index(['radio_operator_id', 'radio_payment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('radio_hours');
        Schema::dropIfExists('radio_payments');
        Schema::table('radio_operators', fn (Blueprint $t) => $t->dropColumn('hourly_rate'));
        Schema::table('radio_settings', fn (Blueprint $t) => $t->dropColumn('hourly_rate'));

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::table('users')->where('role', 'JEFE_OPERADORES')->update(['role' => 'OPERADOR_RADIO']);
            $this->setEnum(array_values(array_diff(self::ROLES, ['JEFE_OPERADORES'])));
        }
    }

    private function setEnum(array $roles): void
    {
        $list = implode(', ', array_map(fn (string $r) => "'{$r}'", $roles));
        DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM({$list}) DEFAULT 'MOZO'");
    }
};
