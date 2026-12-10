<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lo que entregó el cliente en efectivo cuando hubo vuelto (amount = lo que queda en caja). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payments', 'tendered_amount')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->decimal('tendered_amount', 12, 2)->nullable()->after('amount');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payments', 'tendered_amount')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropColumn('tendered_amount');
            });
        }
    }
};
