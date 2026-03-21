<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertHistory extends Model
{
    protected $table = 'alert_history';

    protected $fillable = [
        'alert_rule_id',
        'node_id',
        'severity',
        'metric',
        'value',
        'threshold',
        'message',
        'notified_channels',
        'acknowledged',
        'acknowledged_by',
        'acknowledged_at',
        'resolved',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'notified_channels' => 'array',
            'acknowledged' => 'boolean',
            'resolved' => 'boolean',
            'acknowledged_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function alertRule(): BelongsTo
    {
        return $this->belongsTo(AlertRule::class);
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function acknowledgedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }
}
