<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Panel de despliegues: quién anuló un cambio, o pidió parar el que estaba en marcha. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deployment_requests', function (Blueprint $table) {
            $table->string('cancelled_by', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('deployment_requests', function (Blueprint $table) {
            $table->dropColumn('cancelled_by');
        });
    }
};
