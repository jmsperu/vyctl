<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('directory_servers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('node_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->enum('type', ['ldap', 'active_directory'])->default('active_directory');
            $table->string('host');
            $table->integer('port')->default(389);
            $table->boolean('use_ssl')->default(false);
            $table->boolean('use_tls')->default(false);
            $table->string('base_dn');
            $table->string('bind_dn')->nullable();
            $table->text('bind_password')->nullable();
            $table->string('user_search_base')->nullable();
            $table->string('user_filter')->default('(objectClass=user)');
            $table->string('group_search_base')->nullable();
            $table->string('group_filter')->default('(objectClass=group)');
            $table->enum('status', ['connected', 'disconnected', 'error', 'unchecked'])->default('unchecked');
            $table->text('status_message')->nullable();
            $table->timestamp('last_sync_at')->nullable();
            $table->integer('sync_interval_minutes')->default(60);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('directory_servers');
    }
};
