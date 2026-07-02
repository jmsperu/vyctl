<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suricata_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('node_id')->constrained()->cascadeOnDelete();
            $table->timestamp('alert_timestamp');
            $table->unsignedInteger('signature_id')->nullable();
            $table->string('signature')->nullable();
            $table->unsignedTinyInteger('severity')->default(3); // 1=high, 2=medium, 3=low
            $table->string('category')->nullable();
            $table->string('src_ip')->nullable();
            $table->unsignedInteger('src_port')->nullable();
            $table->string('dest_ip')->nullable();
            $table->unsignedInteger('dest_port')->nullable();
            $table->string('protocol')->nullable();
            $table->string('action')->nullable(); // allowed, blocked
            $table->json('raw')->nullable();
            $table->timestamps();

            $table->index('alert_timestamp');
            $table->index('src_ip');
            $table->index('severity');
            $table->index(['node_id', 'alert_timestamp']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suricata_alerts');
    }
};
