<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('config_drift_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('node_id')->constrained()->cascadeOnDelete();
            $table->foreignId('baseline_id')->nullable()->constrained('config_baselines')->cascadeOnDelete();
            $table->json('added_lines');
            $table->json('removed_lines');
            $table->timestamp('detected_at');
            $table->timestamp('acknowledged_at')->nullable();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users');

            $table->index(['node_id', 'detected_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('config_drift_events');
    }
};
