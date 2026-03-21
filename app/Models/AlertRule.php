<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AlertRule extends Model
{
    protected $fillable = [
        'name',
        'description',
        'metric',
        'operator',
        'threshold',
        'duration_seconds',
        'node_id',
        'enabled',
        'cooldown_minutes',
        'notification_channel_ids',
        'severity',
        'last_triggered_at',
    ];

    protected function casts(): array
    {
        return [
            'notification_channel_ids' => 'array',
            'enabled' => 'boolean',
            'threshold' => 'float',
            'last_triggered_at' => 'datetime',
        ];
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function alertHistory(): HasMany
    {
        return $this->hasMany(AlertHistory::class);
    }
}
