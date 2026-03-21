<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remediation_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('alert_metric');
            $table->string('alert_severity')->nullable();
            $table->foreignId('node_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action_type'); // run_command, restart_service, failover_route, notify_only
            $table->json('action_config');
            $table->integer('cooldown_minutes')->default(30);
            $table->boolean('enabled')->default(true);
            $table->timestamp('last_triggered_at')->nullable();
            $table->integer('trigger_count')->default(0);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remediation_rules');
    }
};
