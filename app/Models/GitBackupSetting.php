<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GitBackupSetting extends Model
{
    protected $fillable = [
        'repo_url',
        'branch',
        'ssh_private_key',
        'username',
        'token',
        'auto_backup',
        'last_pushed_at',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'auto_backup' => 'boolean',
            'ssh_private_key' => 'encrypted',
            'token' => 'encrypted',
            'last_pushed_at' => 'datetime',
        ];
    }

    public static function current(): ?self
    {
        return static::first();
    }
}
