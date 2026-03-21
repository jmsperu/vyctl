<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('config_baselines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('node_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->longText('config_commands');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();

            $table->index('node_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('config_baselines');
    }
};
