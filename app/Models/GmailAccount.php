<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOwner;
use App\Models\Concerns\CascadesSoftDelete;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class GmailAccount extends Model
{
    use BelongsToOwner, CascadesSoftDelete, SoftDeletes;

    protected $fillable = [
        'email',
        'name',
        'app_password',
        'is_default',
        'is_active',
        'last_error',
        'connected_at',
        'last_used_at',
        'ads_imap_last_uid',
    ];

    protected function casts(): array
    {
        return [
            'app_password' => 'encrypted',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'connected_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    public function emailLogs(): HasMany
    {
        return $this->hasMany(EmailLog::class);
    }

    public static function isPersonalToOwner(): bool
    {
        return true;
    }

    public function markAsDefault(): void
    {
        DB::transaction(function (): void {
            static::query()->where('user_id', $this->user_id)->whereKeyNot($this->id)->update(['is_default' => false]);
            $this->forceFill(['is_default' => true, 'is_active' => true])->save();
        });
    }

    public static function defaultActive(): ?self
    {
        return static::sendable()->first();
    }

    /** @return Collection<int, self> */
    public static function sendable(): Collection
    {
        return static::query()
            ->where('is_active', true)
            ->whereNotNull('app_password')
            ->orderByDesc('is_default')
            ->orderByDesc('connected_at')
            ->get();
    }

    public static function normalizeAppPassword(string $password): string
    {
        return preg_replace('/\s+/', '', $password) ?? '';
    }
}
