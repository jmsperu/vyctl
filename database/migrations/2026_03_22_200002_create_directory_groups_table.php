<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('directory_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('directory_server_id')->constrained()->cascadeOnDelete();
            $table->string('dn');
            $table->string('cn');
            $table->string('display_name')->nullable();
            $table->text('description')->nullable();
            $table->integer('member_count')->default(0);
            $table->json('members')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['directory_server_id', 'dn']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('directory_groups');
    }
};
