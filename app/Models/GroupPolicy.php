<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GroupPolicy extends Model
{
    protected $fillable = [
        'directory_group_id',
        'node_id',
        'name',
        'policy_type',
        'config',
        'enabled',
        'priority',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'config' => 'array',
            'enabled' => 'boolean',
            'priority' => 'integer',
        ];
    }

    public function directoryGroup(): BelongsTo
    {
        return $this->belongsTo(DirectoryGroup::class);
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function scopeEnabled($query)
    {
        return $query->where('enabled', true);
    }

    public function scopeByType($query, string $type)
    {
        return $query->where('policy_type', $type);
    }

    public function scopeForNode($query, int $nodeId)
    {
        return $query->where('node_id', $nodeId);
    }

    public static function policyTypes(): array
    {
        return [
            'web_filter' => 'Web Filtering',
            'app_control' => 'Application Control',
            'firewall_zone' => 'Firewall Zone',
            'bandwidth_limit' => 'Bandwidth Limit',
            'proxy_rule' => 'Proxy Rule',
        ];
    }
}
