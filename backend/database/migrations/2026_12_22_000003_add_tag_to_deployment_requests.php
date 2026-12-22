<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Panel de despliegues: la etiqueta que se pone a una versión al subirla a producción. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deployment_requests', function (Blueprint $table) {
            $table->string('tag', 40)->nullable()->after('version');
        });
    }

    public function down(): void
    {
        Schema::table('deployment_requests', function (Blueprint $table) {
            $table->dropColumn('tag');
        });
    }
};
