<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mercado Pago pasa a ser un medio de cobro propio (antes se cobraba como QR o
 * transferencia y el arqueo no lo separaba). Agrega MERCADOPAGO a los enum de
 * payments y table_sessions. En MySQL/MariaDB los enum son estrictos.
 */
return new class extends Migration
{
    private const ORIGINAL = ['EFECTIVO', 'DEBITO', 'CREDITO', 'TRANSFERENCIA', 'QR', 'MIXTO'];

    private const NUEVO = ['EFECTIVO', 'DEBITO', 'CREDITO', 'TRANSFERENCIA', 'QR', 'MIXTO', 'MERCADOPAGO'];

    public function up(): void
    {
        $this->cambiarEnum(self::NUEVO);
    }

    public function down(): void
    {
        // Los cobros con Mercado Pago vuelven a QR, que es el medio más parecido.
        foreach (['payments', 'table_sessions'] as $tabla) {
            if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, 'payment_method') && $this->esMysql()) {
                DB::table($tabla)->where('payment_method', 'MERCADOPAGO')->update(['payment_method' => 'QR']);
            }
        }

        $this->cambiarEnum(self::ORIGINAL);
    }

    private function cambiarEnum(array $valores): void
    {
        if (! $this->esMysql()) {
            // SQLite y Postgres de los tests no usan enum nativo acá.
            return;
        }

        $lista = implode(',', array_map(fn (string $m) => "'".$m."'", $valores));

        // Se mantiene la nulabilidad de cada tabla: payments es NOT NULL, table_sessions acepta null.
        foreach (['payments' => 'NOT NULL', 'table_sessions' => 'NULL'] as $tabla => $nulabilidad) {
            if (! Schema::hasTable($tabla) || ! Schema::hasColumn($tabla, 'payment_method')) {
                continue;
            }

            DB::statement("ALTER TABLE {$tabla} MODIFY payment_method ENUM({$lista}) {$nulabilidad}");
        }
    }

    private function esMysql(): bool
    {
        return in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
};
