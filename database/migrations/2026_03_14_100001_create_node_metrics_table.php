<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('node_metrics', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('node_id')->constrained()->cascadeOnDelete();
            $table->string('metric_type')->index();
            $table->string('metric_key')->nullable();
            $table->decimal('value', 20, 4);
            $table->timestamp('recorded_at')->index();

            $table->index(['node_id', 'metric_type', 'metric_key', 'recorded_at'], 'node_metrics_composite_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('node_metrics');
    }
};
