<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('git_backup_settings', function (Blueprint $table) {
            $table->id();
            $table->string('repo_url');
            $table->string('branch')->default('main');
            $table->text('ssh_private_key')->nullable();
            $table->string('username')->nullable();
            $table->string('token')->nullable();
            $table->boolean('auto_backup')->default(false);
            $table->timestamp('last_pushed_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('git_backup_settings');
    }
};
