<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Team extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'owner_id',
        'max_nodes',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'team_user')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function nodes(): HasMany
    {
        return $this->hasMany(Node::class);
    }

    public function hasMember(User $user): bool
    {
        return $this->members()->where('user_id', $user->id)->exists();
    }

    public function memberRole(User $user): ?string
    {
        $member = $this->members()->where('user_id', $user->id)->first();
        return $member?->pivot->role;
    }

    public function isOwner(User $user): bool
    {
        return $this->owner_id === $user->id;
    }

    public function canManageMembers(User $user): bool
    {
        $role = $this->memberRole($user);
        return in_array($role, ['owner', 'admin']);
    }

    public function canManageNodes(User $user): bool
    {
        $role = $this->memberRole($user);
        return in_array($role, ['owner', 'admin']);
    }

    public function canWrite(User $user): bool
    {
        $role = $this->memberRole($user);
        return in_array($role, ['owner', 'admin', 'operator']);
    }

    public function canAddNodes(): bool
    {
        return $this->nodes()->count() < $this->max_nodes;
    }

    public function getSubdomainUrl(): string
    {
        $domain = config('app.root_domain', 'vyctl.com');
        $scheme = config('app.url_scheme', 'https');
        return "{$scheme}://{$this->slug}.{$domain}";
    }

    public static function generateSlug(string $name): string
    {
        $slug = Str::slug($name);
        if (empty($slug)) {
            $slug = 'team';
        }

        $reserved = ['www', 'admin', 'api', 'demo', 'app', 'mail', 'smtp', 'ftp', 'ns1', 'ns2', 'cdn', 'static', 'assets', 'status', 'docs', 'help', 'support', 'blog'];
        $original = $slug;
        $counter = 1;

        while (in_array($slug, $reserved) || static::where('slug', $slug)->exists()) {
            $slug = $original . '-' . $counter;
            $counter++;
        }

        return $slug;
    }
}
