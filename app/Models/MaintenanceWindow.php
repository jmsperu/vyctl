<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

class MaintenanceWindow extends Model
{
    protected $fillable = [
        'node_id',
        'title',
        'description',
        'starts_at',
        'ends_at',
        'created_by',
        'suppress_alerts',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'suppress_alerts' => 'boolean',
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

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('starts_at', '<=', now())
                     ->where('ends_at', '>=', now());
    }

    public static function isNodeInMaintenance(int $nodeId): bool
    {
        return static::active()
            ->where(function ($q) use ($nodeId) {
                $q->whereNull('node_id')
                  ->orWhere('node_id', $nodeId);
            })
            ->where('suppress_alerts', true)
            ->exists();
    }
}
