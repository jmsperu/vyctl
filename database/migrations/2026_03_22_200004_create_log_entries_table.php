<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('log_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('node_id')->constrained()->cascadeOnDelete();
            $table->enum('source', [
                'suricata',
                'crowdsec',
                'squid',
                'auth',
                'syslog',
                'firewall',
                'kernel',
            ]);
            $table->string('severity')->default('info');
            $table->string('facility')->nullable();
            $table->string('process')->nullable();
            $table->string('src_ip')->nullable();
            $table->string('dest_ip')->nullable();
            $table->integer('src_port')->nullable();
            $table->integer('dest_port')->nullable();
            $table->string('protocol')->nullable();
            $table->string('action')->nullable();
            $table->text('message');
            $table->json('raw')->nullable();
            $table->timestamp('logged_at');
            $table->timestamps();

            $table->index(['node_id', 'source', 'logged_at']);
            $table->index(['severity', 'logged_at']);
            $table->index('logged_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_entries');
    }
};
