<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConfigTemplate extends Model
{
    protected $fillable = [
        'name',
        'description',
        'category',
        'commands',
        'created_by',
        'is_public',
    ];

    protected function casts(): array
    {
        return [
            'commands' => 'array',
            'is_public' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
