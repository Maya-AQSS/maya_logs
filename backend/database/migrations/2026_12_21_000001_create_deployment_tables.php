<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Panel de despliegues: lo que informan los agentes de cada entorno (config/deployments.php).
 *
 *   deployment_states    una fila por servicio y entorno: lo que corre ahora
 *   deployment_releases  una fila por servicio y versión: etiqueta, imagen y registry
 *   deployment_events    historial: cambios de versión, fallos y recuperaciones
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deployment_states', function (Blueprint $table) {
            $table->id();
            $table->string('service', 60);
            $table->string('environment', 10);
            $table->string('name', 120);
            $table->string('kind', 20);
            $table->string('running_version', 190)->nullable();
            $table->string('expected_version', 190)->nullable();
            $table->string('status', 10);
            $table->string('health', 10);
            $table->string('deploy_status', 10);
            $table->unsignedSmallInteger('replicas_ready')->default(0);
            $table->unsignedSmallInteger('replicas_desired')->default(0);
            $table->timestampTz('deployed_at')->nullable();
            $table->string('deployed_by', 120)->nullable();
            $table->string('deploy_url', 500)->nullable();
            $table->string('message', 1000)->nullable();
            $table->jsonb('details')->nullable();
            $table->timestampTz('reported_at');
            $table->timestamps();

            $table->unique(['service', 'environment']);
        });

        Schema::create('deployment_releases', function (Blueprint $table) {
            $table->id();
            $table->string('service', 60);
            $table->string('version', 190);
            $table->string('tag', 190)->nullable();
            $table->string('commit', 40)->nullable();
            $table->timestampTz('released_at')->nullable();
            $table->string('image_status', 10);
            $table->string('image_url', 500)->nullable();
            $table->string('registry_status', 10);
            $table->timestampTz('reported_at');
            $table->timestamps();

            $table->unique(['service', 'version']);
            $table->index(['service', 'released_at']);
        });

        Schema::create('deployment_events', function (Blueprint $table) {
            $table->id();
            $table->string('service', 60);
            $table->string('environment', 10);
            $table->string('type', 20);
            $table->string('from_version', 190)->nullable();
            $table->string('to_version', 190)->nullable();
            $table->string('url', 500)->nullable();
            $table->string('message', 1000)->nullable();
            $table->timestampTz('occurred_at');

            $table->index(['service', 'environment', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deployment_events');
        Schema::dropIfExists('deployment_releases');
        Schema::dropIfExists('deployment_states');
    }
};
