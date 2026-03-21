<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConfigDriftEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'node_id',
        'baseline_id',
        'added_lines',
        'removed_lines',
        'detected_at',
        'acknowledged_at',
        'acknowledged_by',
    ];

    protected function casts(): array
    {
        return [
            'added_lines' => 'array',
            'removed_lines' => 'array',
            'detected_at' => 'datetime',
            'acknowledged_at' => 'datetime',
        ];
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function baseline(): BelongsTo
    {
        return $this->belongsTo(ConfigBaseline::class, 'baseline_id');
    }

    public function acknowledgedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }
}
