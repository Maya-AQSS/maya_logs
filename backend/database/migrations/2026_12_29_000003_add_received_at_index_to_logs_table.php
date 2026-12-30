<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** CREATE INDEX CONCURRENTLY no admite transacción; a cambio, el worker sigue guardando logs. */
    public $withinTransaction = false;

    /** Las reglas de aviso cuentan cada minuto los que acaban de llegar. */
    public function up(): void
    {
        Schema::table('logs', function (Blueprint $table) {
            $table->index('received_at')->online();
        });
    }

    public function down(): void
    {
        Schema::table('logs', function (Blueprint $table) {
            $table->dropIndex(['received_at']);
        });
    }
};
