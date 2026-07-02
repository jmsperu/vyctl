<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationPolicy extends Model
{
    protected $table = 'application_policies';

    protected $fillable = [
        'node_id',
        'name',
        'application',
        'category',
        'action',
        'bandwidth_limit',
        'group_name',
        'schedule',
        'priority',
        'enabled',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'enabled' => 'boolean',
        ];
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }
}
