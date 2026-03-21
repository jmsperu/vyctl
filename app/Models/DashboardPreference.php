<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DashboardPreference extends Model
{
    protected $fillable = [
        'user_id',
        'widgets',
        'layout',
    ];

    protected function casts(): array
    {
        return [
            'widgets' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function defaultWidgets(): array
    {
        return [
            ['id' => 'system_info', 'label' => 'System Info', 'visible' => true, 'size' => 'normal'],
            ['id' => 'cpu_memory', 'label' => 'CPU & Memory', 'visible' => true, 'size' => 'normal'],
            ['id' => 'interfaces', 'label' => 'Interfaces', 'visible' => true, 'size' => 'wide'],
            ['id' => 'ntp', 'label' => 'NTP Status', 'visible' => true, 'size' => 'normal'],
            ['id' => 'firewall', 'label' => 'Firewall', 'visible' => true, 'size' => 'normal'],
            ['id' => 'bgp', 'label' => 'BGP Sessions', 'visible' => true, 'size' => 'normal'],
            ['id' => 'vpn', 'label' => 'VPN Status', 'visible' => true, 'size' => 'normal'],
            ['id' => 'recent_alerts', 'label' => 'Recent Alerts', 'visible' => true, 'size' => 'wide'],
            ['id' => 'storage', 'label' => 'Storage', 'visible' => true, 'size' => 'normal'],
        ];
    }

    public static function forUser(int $userId): self
    {
        return static::firstOrNew(
            ['user_id' => $userId],
            ['widgets' => static::defaultWidgets(), 'layout' => 'default']
        );
    }
}
