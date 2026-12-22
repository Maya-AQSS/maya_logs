<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Panel de despliegues: los cambios de versión pedidos desde el panel, que recoge y ejecuta el agente del entorno. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deployment_requests', function (Blueprint $table) {
            $table->id();
            $table->string('service', 60);
            $table->string('environment', 10);
            $table->string('action', 10);
            $table->string('version', 190);
            $table->string('from_version', 190)->nullable();
            // En ensayo solo se calcula qué cambiaría.
            $table->boolean('rehearsal');
            $table->string('status', 10);
            $table->string('requested_by', 64);
            $table->string('requested_by_name', 120)->nullable();
            $table->string('message', 1000)->nullable();
            $table->string('url', 500)->nullable();
            $table->text('log')->nullable();
            $table->timestampTz('cancel_requested_at')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestamps();

            $table->index(['environment', 'status']);
            $table->index(['service', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deployment_requests');
    }
};
