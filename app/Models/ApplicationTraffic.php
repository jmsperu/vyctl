<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationTraffic extends Model
{
    protected $table = 'application_traffic';

    protected $fillable = [
        'node_id',
        'sampled_at',
        'application',
        'category',
        'protocol',
        'src_ip',
        'dst_ip',
        'bytes_in',
        'bytes_out',
        'packets_in',
        'packets_out',
        'flows',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'sampled_at' => 'datetime',
            'bytes_in' => 'integer',
            'bytes_out' => 'integer',
            'packets_in' => 'integer',
            'packets_out' => 'integer',
            'flows' => 'integer',
            'metadata' => 'array',
        ];
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }
}
