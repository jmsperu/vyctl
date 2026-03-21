<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

class NodeMetric extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'node_id',
        'metric_type',
        'metric_key',
        'value',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'float',
            'recorded_at' => 'datetime',
        ];
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function scopeForType(Builder $query, string $type): Builder
    {
        return $query->where('metric_type', $type);
    }

    public function scopeForKey(Builder $query, string $key): Builder
    {
        return $query->where('metric_key', $key);
    }

    public function scopeBetween(Builder $query, $from, $to): Builder
    {
        return $query->whereBetween('recorded_at', [$from, $to]);
    }
}
