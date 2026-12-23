<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Panel de despliegues: los módulos de una imagen de Odoo. Publicarla puede llevar una etiqueta por módulo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deployment_releases', function (Blueprint $table) {
            $table->jsonb('modules')->nullable();
        });
        Schema::table('deployment_requests', function (Blueprint $table) {
            $table->string('tag', 500)->nullable()->change();
        });
    }

    /** La columna `tag` se queda ancha: acortarla fallaría con las peticiones de Odoo ya guardadas. */
    public function down(): void
    {
        Schema::table('deployment_releases', function (Blueprint $table) {
            $table->dropColumn('modules');
        });
    }
};
