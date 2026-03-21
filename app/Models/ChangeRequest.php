<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChangeRequest extends Model
{
    protected $fillable = [
        'node_id',
        'requested_by',
        'title',
        'description',
        'commands',
        'status',
        'reviewed_by',
        'review_comment',
        'reviewed_at',
        'applied_at',
        'apply_output',
    ];

    protected function casts(): array
    {
        return [
            'commands' => 'array',
            'reviewed_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    public function scopeForNode(Builder $query, int $nodeId): Builder
    {
        return $query->where('node_id', $nodeId);
    }
}
