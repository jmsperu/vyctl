<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BackupSchedule extends Model
{
    protected $fillable = [
        'node_id',
        'backup_destination_id',
        'frequency',
        'cron_expression',
        'time',
        'day_of_week',
        'day_of_month',
        'retention_count',
        'is_active',
        'last_run_at',
        'next_run_at',
    ];

    protected function casts(): array
    {
        return [
            'retention_count' => 'integer',
            'is_active' => 'boolean',
            'last_run_at' => 'datetime',
            'next_run_at' => 'datetime',
        ];
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(Node::class);
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(BackupDestination::class, 'backup_destination_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(BackupLog::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeDue(Builder $query): Builder
    {
        return $query->where('next_run_at', '<=', now());
    }

    /**
     * Calculate the next run time based on frequency settings.
     */
    public function calculateNextRunAt(): \Carbon\Carbon
    {
        $now = now();

        return match ($this->frequency) {
            'hourly' => $now->copy()->addHour()->startOfHour(),
            'daily' => $this->nextDaily($now),
            'weekly' => $this->nextWeekly($now),
            'monthly' => $this->nextMonthly($now),
            'custom' => $this->nextFromCron($now),
            default => $now->copy()->addDay(),
        };
    }

    private function nextDaily(\Carbon\Carbon $now): \Carbon\Carbon
    {
        [$hour, $minute] = explode(':', $this->time ?: '02:00');
        $next = $now->copy()->setTime((int) $hour, (int) $minute, 0);
        if ($next->lte($now)) {
            $next->addDay();
        }
        return $next;
    }

    private function nextWeekly(\Carbon\Carbon $now): \Carbon\Carbon
    {
        [$hour, $minute] = explode(':', $this->time ?: '02:00');
        $dayOfWeek = (int) ($this->day_of_week ?? 0);
        $next = $now->copy()->next($dayOfWeek)->setTime((int) $hour, (int) $minute, 0);
        if ($next->lte($now)) {
            $next->addWeek();
        }
        return $next;
    }

    private function nextMonthly(\Carbon\Carbon $now): \Carbon\Carbon
    {
        [$hour, $minute] = explode(':', $this->time ?: '02:00');
        $dayOfMonth = min((int) ($this->day_of_month ?? 1), 28);
        $next = $now->copy()->day($dayOfMonth)->setTime((int) $hour, (int) $minute, 0);
        if ($next->lte($now)) {
            $next->addMonth();
        }
        return $next;
    }

    private function nextFromCron(\Carbon\Carbon $now): \Carbon\Carbon
    {
        // Simple fallback: run daily at the configured time if cron parsing is unavailable
        // For production, consider using dragonmantank/cron-expression package
        if ($this->cron_expression) {
            try {
                $cron = new \Cron\CronExpression($this->cron_expression);
                return \Carbon\Carbon::instance($cron->getNextRunDate($now->toDateTime()));
            } catch (\Exception $e) {
                // Fall back to daily
            }
        }
        return $this->nextDaily($now);
    }
}
