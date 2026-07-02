<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebProxyLog extends Model
{
    protected $fillable = [
        'node_id',
        'logged_at',
        'client_ip',
        'username',
        'domain',
        'url',
        'http_method',
        'http_status',
        'bytes',
        'action',
        'category',
        'content_type',
        'duration_ms',
    ];

    protected function casts(): array
    {
        return [
            'logged_at' => 'datetime',
            'http_status' => 'integer',
            'bytes' => 'integer',
            'duration_ms' => 'integer',
        ];
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }
}
