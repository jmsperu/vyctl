<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('application_traffic', function (Blueprint $table) {
            $table->id();
            $table->foreignId('node_id')->constrained()->cascadeOnDelete();
            $table->timestamp('sampled_at');
            $table->string('application');           // e.g. "YouTube", "BitTorrent", "Facebook"
            $table->string('category')->nullable();   // e.g. "Streaming", "Social Media", "P2P"
            $table->string('protocol')->nullable();   // e.g. "TLS", "HTTP", "QUIC"
            $table->string('src_ip')->nullable();
            $table->string('dst_ip')->nullable();
            $table->unsignedBigInteger('bytes_in')->default(0);
            $table->unsignedBigInteger('bytes_out')->default(0);
            $table->unsignedBigInteger('packets_in')->default(0);
            $table->unsignedBigInteger('packets_out')->default(0);
            $table->unsignedInteger('flows')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index('sampled_at');
            $table->index('application');
            $table->index('category');
            $table->index('src_ip');
            $table->index(['node_id', 'sampled_at']);
            $table->index(['node_id', 'application', 'sampled_at']);
        });

        Schema::create('application_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('node_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('application')->nullable();   // specific app, or null if category-wide
            $table->string('category')->nullable();       // category, or null if app-specific
            $table->string('action');                     // block, allow, throttle
            $table->string('bandwidth_limit')->nullable(); // e.g. "10mbit" for throttle
            $table->string('group_name')->nullable();      // AD group or local group
            $table->string('schedule')->nullable();        // e.g. "business-hours"
            $table->unsignedInteger('priority')->default(100);
            $table->boolean('enabled')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['node_id', 'enabled']);
            $table->index('application');
            $table->index('category');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_policies');
        Schema::dropIfExists('application_traffic');
    }
};
