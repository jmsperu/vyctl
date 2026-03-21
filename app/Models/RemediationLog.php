<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RemediationLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'rule_id',
        'node_id',
        'alert_history_id',
        'trigger_metric',
        'trigger_value',
        'action_taken',
        'output',
        'status',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(RemediationRule::class, 'rule_id');
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function alertHistory(): BelongsTo
    {
        return $this->belongsTo(AlertHistory::class, 'alert_history_id');
    }
}
