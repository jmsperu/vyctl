<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wan_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('node_id')->constrained()->cascadeOnDelete();
            $table->string('interface');
            $table->string('event_type'); // 'up', 'down', 'degraded'
            $table->text('details')->nullable();
            $table->timestamp('recorded_at')->index();
            $table->timestamps();

            $table->index(['node_id', 'interface', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wan_events');
    }
};
