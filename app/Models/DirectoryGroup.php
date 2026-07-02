<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DirectoryGroup extends Model
{
    protected $fillable = [
        'directory_server_id',
        'dn',
        'cn',
        'display_name',
        'description',
        'member_count',
        'members',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'members' => 'array',
            'member_count' => 'integer',
            'last_synced_at' => 'datetime',
        ];
    }

    public function directoryServer(): BelongsTo
    {
        return $this->belongsTo(DirectoryServer::class);
    }

    public function policies(): HasMany
    {
        return $this->hasMany(GroupPolicy::class);
    }

    public function activePolicies(): HasMany
    {
        return $this->hasMany(GroupPolicy::class)->where('enabled', true);
    }

    public function getDisplayNameAttribute($value): string
    {
        return $value ?: $this->cn;
    }
}
