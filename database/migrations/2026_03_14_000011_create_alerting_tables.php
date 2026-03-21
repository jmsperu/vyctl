<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_channels', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('type', ['slack', 'email', 'sms', 'webhook', 'xcobean_sms', 'twilio']);
            $table->text('config'); // encrypted JSON
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('alert_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('metric'); // cpu, memory, interface_down, bgp_session_down, node_offline, firewall_drops, disk_usage, vpn_tunnel_down, wireguard_peer_down, ntp_unsync, custom
            $table->string('operator'); // gt, lt, eq, ne
            $table->decimal('threshold', 12, 4)->nullable();
            $table->integer('duration_seconds')->default(0);
            $table->foreignId('node_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('enabled')->default(true);
            $table->integer('cooldown_minutes')->default(30);
            $table->text('notification_channel_ids'); // JSON array of channel IDs
            $table->enum('severity', ['critical', 'warning', 'info']);
            $table->dateTime('last_triggered_at')->nullable();
            $table->timestamps();
        });

        Schema::create('alert_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alert_rule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('node_id')->nullable()->constrained()->nullOnDelete();
            $table->string('severity');
            $table->string('metric');
            $table->string('value')->nullable();
            $table->string('threshold')->nullable();
            $table->text('message');
            $table->text('notified_channels'); // JSON
            $table->boolean('acknowledged')->default(false);
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('acknowledged_at')->nullable();
            $table->boolean('resolved')->default(false);
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_history');
        Schema::dropIfExists('alert_rules');
        Schema::dropIfExists('notification_channels');
    }
};
