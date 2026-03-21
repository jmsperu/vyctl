<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConfigBaseline extends Model
{
    protected $fillable = [
        'node_id',
        'name',
        'config_commands',
        'created_by',
    ];

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function driftEvents(): HasMany
    {
        return $this->hasMany(ConfigDriftEvent::class, 'baseline_id');
    }
}
