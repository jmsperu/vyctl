<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ip_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('node_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('subnet'); // e.g. '10.0.0.0/24'
            $table->string('ip_address')->index();
            $table->string('hostname')->nullable();
            $table->string('interface')->nullable();
            $table->string('type')->default('manual'); // static, dhcp, vip, loopback, manual
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['ip_address', 'subnet']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ip_allocations');
    }
};
