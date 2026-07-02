<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrowdSecDecision extends Model
{
    protected $fillable = [
        'node_id',
        'decision_id',
        'origin',
        'type',
        'scope',
        'value',
        'reason',
        'country',
        'as_name',
        'started_at',
        'expires_at',
        'is_active',
        'raw',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
            'raw' => 'array',
        ];
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function scopeForNode($query, int $nodeId)
    {
        return $query->where('node_id', $nodeId);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });
    }

    public function scopeExpired($query)
    {
        return $query->where(function ($q) {
            $q->where('is_active', false)
                ->orWhere('expires_at', '<=', now());
        });
    }
}
