<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'email',
        'password',
        'duo_username',
        'trial_expires_at',
        'max_nodes',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'trial_expires_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isOperator(): bool
    {
        return in_array($this->role, ['admin', 'operator']);
    }

    public function isReadonly(): bool
    {
        return $this->role === 'readonly';
    }

    public function canWrite(): bool
    {
        return $this->isOperator();
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_type !== null && $this->two_factor_confirmed_at !== null;
    }

    public function hasTotpEnabled(): bool
    {
        return $this->two_factor_type === 'totp' && $this->two_factor_confirmed_at !== null;
    }

    public function hasDuoEnabled(): bool
    {
        return $this->two_factor_type === 'duo' && $this->two_factor_confirmed_at !== null;
    }

    public function nodes(): HasMany
    {
        return $this->hasMany(Node::class);
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'team_user')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function ownedTeams(): HasMany
    {
        return $this->hasMany(Team::class, 'owner_id');
    }

    public function currentTeam(): ?Team
    {
        $teamId = session('active_team_id');
        if ($teamId) {
            $team = $this->teams()->where('teams.id', $teamId)->first();
            if ($team) return $team;
        }
        return $this->teams()->first();
    }

    public function isOnTrial(): bool
    {
        return $this->trial_expires_at !== null && $this->trial_expires_at->isFuture();
    }

    public function trialExpired(): bool
    {
        return $this->trial_expires_at !== null && $this->trial_expires_at->isPast();
    }

    public function trialDaysRemaining(): int
    {
        if (!$this->trial_expires_at || $this->trial_expires_at->isPast()) {
            return 0;
        }
        return (int) now()->diffInDays($this->trial_expires_at);
    }

    public function canAddNodes(): bool
    {
        if ($this->isAdmin()) return true;
        $team = $this->currentTeam();
        if (!$team) return false;
        return $team->canAddNodes();
    }

    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    public function generateRecoveryCodes(): array
    {
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $codes[] = strtoupper(bin2hex(random_bytes(4))) . '-' . strtoupper(bin2hex(random_bytes(4)));
        }
        $this->two_factor_recovery_codes = $codes;
        $this->save();
        return $codes;
    }

    /**
     * Generate a unique slug from a name.
     */
    public static function generateSlug(string $name): string
    {
        $slug = \Illuminate\Support\Str::slug($name);
        if (empty($slug)) {
            $slug = 'user';
        }

        // Reserved subdomains
        $reserved = ['www', 'admin', 'api', 'demo', 'app', 'mail', 'smtp', 'ftp', 'ns1', 'ns2', 'cdn', 'static', 'assets', 'status', 'docs', 'help', 'support', 'blog'];
        $original = $slug;
        $counter = 1;

        while (in_array($slug, $reserved) || static::where('slug', $slug)->exists()) {
            $slug = $original . '-' . $counter;
            $counter++;
        }

        return $slug;
    }

    /**
     * Get the subdomain URL for this user.
     */
    public function getSubdomainUrl(): string
    {
        $domain = config('app.root_domain', 'vyctl.com');
        $scheme = config('app.url_scheme', 'https');
        return "{$scheme}://{$this->slug}.{$domain}";
    }
}
