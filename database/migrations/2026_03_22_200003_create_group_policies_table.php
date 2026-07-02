<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('group_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('directory_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('node_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->enum('policy_type', [
                'web_filter',
                'app_control',
                'firewall_zone',
                'bandwidth_limit',
                'proxy_rule',
            ]);
            $table->json('config')->nullable();
            $table->boolean('enabled')->default(true);
            $table->integer('priority')->default(100);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['directory_group_id', 'policy_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_policies');
    }
};
