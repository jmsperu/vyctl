<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_reboots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('node_id')->constrained()->cascadeOnDelete();
            $table->timestamp('scheduled_at');
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->string('status')->default('pending'); // pending, executing, completed, cancelled, failed
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_reboots');
    }
};
