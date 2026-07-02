<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Node extends Model
{
    protected $fillable = [
        'name',
        'host',
        'port',
        'api_key',
        'verify_ssl',
        'version',
        'hostname_cache',
        'location',
        'latitude',
        'longitude',
        'contact_name',
        'contact_email',
        'contact_phone',
        'notes',
        'is_default',
        'is_demo',
        'last_seen_at',
        'user_id',
        'team_id',
    ];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'verify_ssl' => 'boolean',
            'is_default' => 'boolean',
            'is_demo' => 'boolean',
            'last_seen_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function isOwnedBy(User $user): bool
    {
        // Check via team membership
        if ($this->team_id) {
            return $this->team->hasMember($user);
        }
        // Legacy fallback
        return $this->user_id === $user->id;
    }

    public function scopeAccessibleBy($query, User $user)
    {
        if ($user->isAdmin()) {
            return $query;
        }
        // Users see nodes belonging to any of their teams
        $teamIds = $user->teams()->pluck('teams.id');
        return $query->whereIn('team_id', $teamIds);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(NodeMetric::class);
    }

    public function configBaselines(): HasMany
    {
        return $this->hasMany(ConfigBaseline::class);
    }

    public function configDriftEvents(): HasMany
    {
        return $this->hasMany(ConfigDriftEvent::class);
    }

    public function aggregatedLogs(): HasMany
    {
        return $this->hasMany(AggregatedLog::class);
    }

    public function webProxyLogs(): HasMany
    {
        return $this->hasMany(WebProxyLog::class);
    }

    public function applicationTraffic(): HasMany
    {
        return $this->hasMany(ApplicationTraffic::class);
    }

    public function applicationPolicies(): HasMany
    {
        return $this->hasMany(ApplicationPolicy::class);
    }

    public static function getDefault(): ?self
    {
        return static::where('is_default', true)->first() ?? static::first();
    }

    /**
     * Create the appropriate VyOS client for this node.
     * Returns DemoVyosClient for demo nodes, real VyosClient otherwise.
     */
    public function makeClient(int $timeout = 30): \App\Services\Vyos\VyosClient
    {
        if ($this->is_demo) {
            return new \App\Services\Vyos\DemoVyosClient();
        }

        return new \App\Services\Vyos\VyosClient(
            $this->host,
            (int) $this->port,
            $this->api_key,
            $this->verify_ssl,
            $timeout
        );
    }
}
