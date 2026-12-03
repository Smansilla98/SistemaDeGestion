<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Momento en que el cliente pidió la cuenta (la mesa queda «esperando cuenta»). */
    public function up(): void
    {
        if (! Schema::hasColumn('table_sessions', 'bill_requested_at')) {
            Schema::table('table_sessions', function (Blueprint $table) {
                $table->timestamp('bill_requested_at')->nullable()->after('ended_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('table_sessions', 'bill_requested_at')) {
            Schema::table('table_sessions', function (Blueprint $table) {
                $table->dropColumn('bill_requested_at');
            });
        }
    }
};
