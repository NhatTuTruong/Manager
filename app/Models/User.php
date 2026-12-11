<?php

namespace App\Models;

use App\Enums\EmploymentStatus;
use App\Enums\UserRole;
use App\Models\Concerns\CascadesSoftDelete;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

#[Fillable(['name', 'email', 'phone', 'password', 'role', 'permissions', 'started_at', 'employment_status', 'avatar_path', 'test_account'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAvatar
{
    /** @use HasFactory<UserFactory> */
    use CascadesSoftDelete, HasFactory, Notifiable, SoftDeletes;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'permissions' => 'array',
            'started_at' => 'date',
            'employment_status' => EmploymentStatus::class,
            'test_account' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (User $user): void {
            if (! $user->isDirty('avatar_path')) {
                return;
            }

            $previous = $user->getOriginal('avatar_path');

            if (filled($previous) && $previous !== $user->avatar_path) {
                Storage::disk('public')->delete($previous);
            }
        });

        static::deleting(function (User $user): void {
            if (filled($user->avatar_path)) {
                Storage::disk('public')->delete($user->avatar_path);
            }
        });
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    public function getFilamentAvatarUrl(): ?string
    {
        if (blank($this->avatar_path)) {
            return null;
        }

        return '/storage/'.$this->avatar_path;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function canManageUsers(): bool
    {
        return $this->isAdmin();
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(StoreAssignment::class, 'assignee_user_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(EmployeeTask::class, 'assignee_user_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(WorkSchedule::class, 'assignee_user_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(EmployeeReport::class, 'assignee_user_id');
    }

    public function canManageData(): bool
    {
        return in_array($this->role, [UserRole::Admin, UserRole::Manager], true);
    }

    public function canAccessPermission(string $permission): bool
    {
        return $this->isAdmin() || in_array($permission, $this->permissions ?? [], true);
    }
}
