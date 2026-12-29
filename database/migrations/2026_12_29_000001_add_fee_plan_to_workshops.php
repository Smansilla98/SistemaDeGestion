<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cuota configurable por taller: por mes o un solo pago, desde cuándo se lleva la cuenta y los
     * aranceles anteriores (para que un aumento no genere deuda en cuotas ya vencidas).
     */
    public function up(): void
    {
        Schema::table('workshops', function (Blueprint $table) {
            $table->string('fee_type', 10)->default('MENSUAL')->after('fee_cents');
            $table->date('billing_from')->nullable()->after('fee_type');
            $table->json('fee_history')->nullable()->after('billing_from');
            $table->date('closed_on')->nullable()->after('status');
        });

        // Los talleres en marcha empiezan a contar cuotas este mes: no aparecen deudas de meses viejos.
        DB::table('workshops')->whereNotIn('status', ['CERRADO', 'FINALIZADO'])
            ->update(['billing_from' => now()->startOfMonth()->toDateString()]);
        // Los terminados conservan el saldo que ya mostraban (arancel menos lo pagado).
        DB::table('workshops')->whereIn('status', ['CERRADO', 'FINALIZADO'])->update(['fee_type' => 'UNICO']);
    }

    public function down(): void
    {
        Schema::table('workshops', fn (Blueprint $table) => $table->dropColumn(['fee_type', 'billing_from', 'fee_history', 'closed_on']));
    }
};
