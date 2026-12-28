<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** CREATE INDEX CONCURRENTLY no admite transacción; a cambio, el worker sigue guardando logs. */
    public $withinTransaction = false;

    /** El listado y el stream piden siempre los últimos logs: sin índice ordenan la tabla entera. */
    public function up(): void
    {
        Schema::table('logs', function (Blueprint $table) {
            $table->index(['created_at', 'id'])->online();
        });
    }

    public function down(): void
    {
        Schema::table('logs', function (Blueprint $table) {
            $table->dropIndex(['created_at', 'id']);
        });
    }
};
