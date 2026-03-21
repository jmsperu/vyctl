<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebhookEndpoint extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'secret',
        'action_type',
        'action_config',
        'enabled',
        'last_triggered_at',
        'trigger_count',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'action_config' => 'array',
            'enabled' => 'boolean',
            'last_triggered_at' => 'datetime',
            'secret' => 'encrypted',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(WebhookLog::class, 'endpoint_id');
    }
}
