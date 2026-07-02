<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('web_proxy_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('node_id')->constrained()->cascadeOnDelete();
            $table->timestamp('logged_at')->index();
            $table->string('client_ip');
            $table->string('username')->nullable();
            $table->string('domain');
            $table->text('url');
            $table->string('http_method')->nullable();
            $table->integer('http_status')->nullable();
            $table->bigInteger('bytes')->default(0);
            $table->string('action')->default('allow'); // allow, block
            $table->string('category')->nullable();
            $table->string('content_type')->nullable();
            $table->integer('duration_ms')->nullable();
            $table->timestamps();

            $table->index(['node_id', 'logged_at']);
            $table->index(['client_ip', 'logged_at']);
            $table->index(['domain', 'logged_at']);
            $table->index(['action', 'logged_at']);
            $table->index(['category', 'logged_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('web_proxy_logs');
    }
};
