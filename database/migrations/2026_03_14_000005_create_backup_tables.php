<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_destinations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type'); // s3, gcs, dropbox, nfs, smb, local
            $table->json('config'); // encrypted JSON with credentials/settings
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_tested_at')->nullable();
            $table->timestamps();
        });

        Schema::create('backup_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('node_id')->constrained()->cascadeOnDelete();
            $table->foreignId('backup_destination_id')->constrained()->cascadeOnDelete();
            $table->string('frequency'); // hourly, daily, weekly, monthly, custom
            $table->string('cron_expression')->nullable();
            $table->string('time')->default('02:00');
            $table->string('day_of_week')->nullable();
            $table->string('day_of_month')->nullable();
            $table->integer('retention_count')->default(30);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('next_run_at')->nullable();
            $table->timestamps();
        });

        Schema::create('backup_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('backup_schedule_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('node_id')->constrained()->cascadeOnDelete();
            $table->foreignId('backup_destination_id')->constrained()->cascadeOnDelete();
            $table->string('status'); // success, failed, running
            $table->string('filename')->nullable();
            $table->integer('size_bytes')->nullable();
            $table->text('error_message')->nullable();
            $table->decimal('duration_seconds', 8, 2)->nullable();
            $table->boolean('is_manual')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_logs');
        Schema::dropIfExists('backup_schedules');
        Schema::dropIfExists('backup_destinations');
    }
};
