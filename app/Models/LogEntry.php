<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LogEntry extends Model
{
    protected $fillable = [
        'node_id',
        'source',
        'severity',
        'facility',
        'process',
        'src_ip',
        'dest_ip',
        'src_port',
        'dest_port',
        'protocol',
        'action',
        'message',
        'raw',
        'logged_at',
    ];

    protected function casts(): array
    {
        return [
            'raw' => 'array',
            'logged_at' => 'datetime',
            'src_port' => 'integer',
            'dest_port' => 'integer',
        ];
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function scopeForNode($query, int $nodeId)
    {
        return $query->where('node_id', $nodeId);
    }

    public function scopeFromSource($query, string $source)
    {
        return $query->where('source', $source);
    }

    public function scopeBySeverity($query, $severity)
    {
        if (is_array($severity)) {
            return $query->whereIn('severity', $severity);
        }
        return $query->where('severity', $severity);
    }

    public function scopeRecent($query, int $hours = 24)
    {
        return $query->where('logged_at', '>=', now()->subHours($hours));
    }

    public function scopeInTimeRange($query, ?string $from = null, ?string $to = null)
    {
        if ($from) {
            $query->where('logged_at', '>=', $from);
        }
        if ($to) {
            $query->where('logged_at', '<=', $to);
        }
        return $query;
    }

    public function scopeSearch($query, ?string $keyword)
    {
        if ($keyword) {
            $query->where(function ($q) use ($keyword) {
                $q->where('message', 'ilike', "%{$keyword}%")
                    ->orWhere('process', 'ilike', "%{$keyword}%")
                    ->orWhere('src_ip', 'like', "%{$keyword}%")
                    ->orWhere('dest_ip', 'like', "%{$keyword}%");
            });
        }
        return $query;
    }

    public static function sources(): array
    {
        return [
            'suricata' => 'Suricata IDS',
            'crowdsec' => 'CrowdSec',
            'squid' => 'Squid Proxy',
            'auth' => 'Authentication',
            'syslog' => 'System Log',
            'firewall' => 'Firewall',
            'kernel' => 'Kernel',
        ];
    }

    public static function severities(): array
    {
        return ['emerg', 'alert', 'crit', 'err', 'warning', 'notice', 'info', 'debug'];
    }
}
