<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aggregated_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('node_id')->constrained()->cascadeOnDelete();
            $table->string('facility')->nullable();
            $table->string('severity');
            $table->string('process')->nullable();
            $table->text('message');
            $table->timestamp('logged_at')->index();
            $table->timestamps();

            $table->index(['node_id', 'logged_at']);
            $table->index(['severity', 'logged_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aggregated_logs');
    }
};
