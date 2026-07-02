<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SuricataAlert extends Model
{
    protected $fillable = [
        'node_id',
        'alert_timestamp',
        'signature_id',
        'signature',
        'severity',
        'category',
        'src_ip',
        'src_port',
        'dest_ip',
        'dest_port',
        'protocol',
        'action',
        'raw',
    ];

    protected function casts(): array
    {
        return [
            'alert_timestamp' => 'datetime',
            'severity' => 'integer',
            'src_port' => 'integer',
            'dest_port' => 'integer',
            'raw' => 'array',
        ];
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function severityLabel(): string
    {
        return match ($this->severity) {
            1 => 'High',
            2 => 'Medium',
            3 => 'Low',
            default => 'Info',
        };
    }

    public function scopeForNode($query, int $nodeId)
    {
        return $query->where('node_id', $nodeId);
    }

    public function scopeRecent($query, int $hours = 24)
    {
        return $query->where('alert_timestamp', '>=', now()->subHours($hours));
    }

    public function scopeBySeverity($query, int $severity)
    {
        return $query->where('severity', $severity);
    }
}
