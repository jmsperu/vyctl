<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('two_factor_type')->nullable()->after('password');
            $table->text('two_factor_secret')->nullable()->after('two_factor_type');
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            $table->string('duo_username')->nullable()->after('two_factor_recovery_codes');
            $table->datetime('two_factor_confirmed_at')->nullable()->after('duo_username');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'two_factor_type',
                'two_factor_secret',
                'two_factor_recovery_codes',
                'duo_username',
                'two_factor_confirmed_at',
            ]);
        });
    }
};
