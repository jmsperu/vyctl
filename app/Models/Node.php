<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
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
        'is_default',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'verify_ssl' => 'boolean',
            'is_default' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public static function getDefault(): ?self
    {
        return static::where('is_default', true)->first() ?? static::first();
    }
}
