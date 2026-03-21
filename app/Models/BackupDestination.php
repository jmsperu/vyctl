<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BackupDestination extends Model
{
    protected $fillable = [
        'name',
        'type',
        'config',
        'is_active',
        'last_tested_at',
    ];

    protected function casts(): array
    {
        return [
            'config' => 'encrypted:array',
            'is_active' => 'boolean',
            'last_tested_at' => 'datetime',
        ];
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(BackupSchedule::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(BackupLog::class);
    }
}
