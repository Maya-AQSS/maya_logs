<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** `created_at` es la hora que trae el log; esta, la de llegada. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('logs', function (Blueprint $table) {
            // Sin valor por defecto: los logs que ya había pasarían por recién llegados.
            $table->timestampTz('received_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('logs', function (Blueprint $table) {
            $table->dropColumn('received_at');
        });
    }
};
