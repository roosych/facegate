<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[Fillable(['rusguard_uuid', 'emp_code', 'first_name', 'last_name', 'middle_name', 'position', 'department', 'photo_path', 'is_active', 'last_synced_at', 'alcohol_skip_until'])]
class Employee extends Model
{
    use HasFactory;

    public function keys(): HasMany
    {
        return $this->hasMany(EmployeeKey::class);
    }

    /** First card value, or null — convenience accessor */
    public function getCardNoAttribute(): ?string
    {
        return $this->keys->where('type', 'card')->first()?->value;
    }

    public function accessPoints(): BelongsToMany
    {
        return $this->belongsToMany(AccessPoint::class, 'access_point_employee', 'employee_id', 'access_point_id')->withTimestamps();
    }

    public function accessEvents(): HasMany
    {
        return $this->hasMany(AccessEvent::class);
    }

    public function syncLogs(): HasMany
    {
        return $this->hasMany(SyncLog::class);
    }

    public function getFullNameAttribute(): string
    {
        return trim(implode(' ', array_filter([$this->last_name, $this->first_name, $this->middle_name])));
    }

    /** Absolute path to the stored photo file, or null if there isn't one on disk. */
    public function photoAbsolutePath(): ?string
    {
        $path = $this->photo_path ? storage_path('app/'.$this->photo_path) : null;

        return $path !== null && file_exists($path) ? $path : null;
    }

    /** Whether the employee is within the post-alcohol-test grace period (test not required right now). */
    public function isAlcoholSkipActive(): bool
    {
        return $this->alcohol_skip_until !== null && $this->alcohol_skip_until->isFuture();
    }

    /**
     * Hikvision terminals, among those linked via RusGuard-synced access point access, that have
     * alcohol detection enabled — the set that a "skip_alcohol" push needs to reach.
     *
     * An access point usually has an entry and an exit terminal, so every terminal of every
     * point is considered. Going through the single-terminal relation instead picked whichever
     * row Postgres returned first, which changes as rows are updated, and silently left an
     * entry terminal with its skip flag set after the grace period ended.
     *
     * @return Collection<int, HikvisionTerminal>
     */
    public function alcoholEnabledTerminals(): Collection
    {
        return $this->accessPoints()
            ->with('hikvisionTerminals')
            ->get()
            ->flatMap(fn (AccessPoint $accessPoint) => $accessPoint->hikvisionTerminals)
            ->filter(fn (HikvisionTerminal $terminal) => (bool) ($terminal->resolvedAlcoholParams()['enabled'] ?? false))
            ->unique('id')
            ->values();
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
            'alcohol_skip_until' => 'datetime',
        ];
    }
}
