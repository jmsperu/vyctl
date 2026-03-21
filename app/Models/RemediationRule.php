<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RemediationRule extends Model
{
    protected $fillable = [
        'name',
        'alert_metric',
        'alert_severity',
        'node_id',
        'action_type',
        'action_config',
        'cooldown_minutes',
        'enabled',
        'last_triggered_at',
        'trigger_count',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'action_config' => 'array',
            'enabled' => 'boolean',
            'last_triggered_at' => 'datetime',
        ];
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(RemediationLog::class, 'rule_id');
    }
}
