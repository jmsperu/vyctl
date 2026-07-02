<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crowdsec_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('node_id')->constrained()->cascadeOnDelete();
            $table->string('decision_id')->nullable(); // CrowdSec decision ID
            $table->string('origin')->nullable(); // cscli, crowdsec, CAPI
            $table->string('type')->nullable(); // ban, captcha, throttle
            $table->string('scope')->nullable(); // Ip, Range, etc.
            $table->string('value')->nullable(); // the IP or range
            $table->string('reason')->nullable(); // scenario name
            $table->string('country')->nullable();
            $table->string('as_name')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->json('raw')->nullable();
            $table->timestamps();

            $table->index('is_active');
            $table->index('value');
            $table->index(['node_id', 'is_active']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crowdsec_decisions');
    }
};
