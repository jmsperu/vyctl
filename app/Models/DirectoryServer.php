<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class DirectoryServer extends Model
{
    protected $fillable = [
        'node_id',
        'name',
        'type',
        'host',
        'port',
        'use_ssl',
        'use_tls',
        'base_dn',
        'bind_dn',
        'bind_password',
        'user_search_base',
        'user_filter',
        'group_search_base',
        'group_filter',
        'status',
        'status_message',
        'last_sync_at',
        'sync_interval_minutes',
        'enabled',
    ];

    protected function casts(): array
    {
        return [
            'bind_password' => 'encrypted',
            'use_ssl' => 'boolean',
            'use_tls' => 'boolean',
            'enabled' => 'boolean',
            'last_sync_at' => 'datetime',
            'port' => 'integer',
            'sync_interval_minutes' => 'integer',
        ];
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function groups(): HasMany
    {
        return $this->hasMany(DirectoryGroup::class);
    }

    public function policies(): HasManyThrough
    {
        return $this->hasManyThrough(GroupPolicy::class, DirectoryGroup::class);
    }

    public function scopeEnabled($query)
    {
        return $query->where('enabled', true);
    }

    public function scopeForNode($query, int $nodeId)
    {
        return $query->where('node_id', $nodeId);
    }

    public function isConnected(): bool
    {
        return $this->status === 'connected';
    }

    public function needsSync(): bool
    {
        if (!$this->last_sync_at) {
            return true;
        }

        return $this->last_sync_at->addMinutes($this->sync_interval_minutes)->isPast();
    }

    public function getLdapUri(): string
    {
        $scheme = $this->use_ssl ? 'ldaps' : 'ldap';
        return "{$scheme}://{$this->host}:{$this->port}";
    }
}
