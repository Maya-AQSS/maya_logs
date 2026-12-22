<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Panel de despliegues por versiones: el título del cambio, la versión que le tocaría y sus pasos en marcha. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deployment_releases', function (Blueprint $table) {
            $table->string('title', 200)->nullable();
            $table->string('next_version', 40)->nullable();
            $table->jsonb('stages')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('deployment_releases', function (Blueprint $table) {
            $table->dropColumn(['title', 'next_version', 'stages']);
        });
    }
};
