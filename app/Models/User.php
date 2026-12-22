<?php

namespace App\Models;

use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements HasLocalePreference
{
    use HasFactory, Notifiable;

    /**
     * member: submits requests and signs where the approval flow names them (department lead,
     * or a member of Procurement / Management). finance: sees every request, pays and exports.
     * auditor: reads everything, changes nothing. admin: people and settings.
     */
    public const ROLES = ['member', 'finance', 'auditor', 'admin'];

    public const THEMES = ['system', 'light', 'dark'];

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'deactivated_by_sync_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'anonymised_at' => 'datetime',
            'substitute_until' => 'date',
        ];
    }

    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class)->withPivot('is_lead')->withTimestamps()->orderBy('sort_order');
    }

    protected static function booted(): void
    {
        static::saving(function (User $user) {
            if ($user->isDirty('is_active')) {
                $user->deactivated_at = $user->is_active ? null : now();
            }
        });
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** Sees every submitted request (finance, admins and auditors). */
    public function seesEverything(): bool
    {
        return $this->hasRole('admin', 'auditor', 'finance');
    }

    public function isFinance(): bool
    {
        return $this->role === 'finance';
    }

    public function inDepartment(string $key): bool
    {
        return $this->departments()->where('departments.key', $key)->exists();
    }

    /** Me, plus everyone who named me as their substitute for today. @return int[] */
    public function actingAs(): array
    {
        return array_merge([$this->id], static::query()->where('substitute_id', $this->id)
            ->whereDate('substitute_until', '>=', today_local()->toDateString())->pluck('id')->all());
    }

    /** @return int[] */
    public function departmentIds(): array
    {
        return $this->relationLoaded('departments')
            ? $this->departments->pluck('id')->all()
            : $this->departments()->pluck('departments.id')->all();
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/u', trim($this->name)) ?: [];
        $first = mb_substr($parts[0] ?? '?', 0, 1);
        $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';

        return mb_strtoupper($first.$last);
    }

    /** Emails are written in the language the person chose, else the company default. */
    public function preferredLocale(): string
    {
        return $this->locale ?: (string) setting('default_locale', config('app.locale'));
    }
}
