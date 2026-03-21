<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remediation_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rule_id')->constrained('remediation_rules')->cascadeOnDelete();
            $table->foreignId('node_id')->constrained()->cascadeOnDelete();
            $table->foreignId('alert_history_id')->nullable()->constrained('alert_history')->nullOnDelete();
            $table->string('trigger_metric');
            $table->string('trigger_value')->nullable();
            $table->text('action_taken');
            $table->text('output')->nullable();
            $table->string('status'); // success, failed, skipped
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remediation_logs');
    }
};
