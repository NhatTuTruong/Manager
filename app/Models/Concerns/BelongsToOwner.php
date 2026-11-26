<?php

namespace App\Models\Concerns;

use App\Models\AffiliateNetwork;
use App\Models\EmailTemplate;
use App\Models\GmailAccount;
use App\Models\GoogleAdsAccount;
use App\Models\GoogleAdsCampaign;
use App\Models\Scopes\OwnerScope;
use App\Models\Store;
use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * Every record belongs to one user (column user_id). Queries are filtered to the
 * current owner, new records get the owner automatically, and links to another
 * user's records are rejected.
 *
 * @mixin Model
 */
trait BelongsToOwner
{
    public static function bootBelongsToOwner(): void
    {
        static::addGlobalScope(new OwnerScope);

        static::saving(function (Model $model): void {
            $model->assignOwner();
            $model->guardOwnerReferences();
        });
    }

    public function initializeBelongsToOwner(): void
    {
        $this->mergeCasts(['user_id' => 'integer']);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Personal records (settings, mailboxes, exchange rates) stay private even for admins. */
    public static function isPersonalToOwner(): bool
    {
        return false;
    }

    protected function assignOwner(): void
    {
        if (! $this->exists && $this->getAttribute('user_id') === null) {
            $inherited = $this->inheritedOwnerId();
            $current = Tenancy::id();

            if ($inherited !== null && $current !== null && $inherited !== $current && ! Tenancy::viewsAll()) {
                throw ValidationException::withMessages([
                    'user_id' => 'Dữ liệu liên kết thuộc về người dùng khác.',
                ]);
            }

            $this->setAttribute('user_id', $inherited ?? $current);

            return;
        }

        if ($this->exists && $this->isDirty('user_id') && ! Tenancy::viewsAll()) {
            throw ValidationException::withMessages([
                'user_id' => 'Không thể chuyển dữ liệu sang người dùng khác.',
            ]);
        }
    }

    /** Child records (commission, payment, cost...) belong to the owner of their parent. */
    protected function inheritedOwnerId(): ?int
    {
        $parents = [
            'store_id' => Store::class,
            'google_ads_campaign_id' => GoogleAdsCampaign::class,
            'google_ads_account_id' => GoogleAdsAccount::class,
        ];

        foreach ($parents as $column => $parent) {
            $id = $this->getAttributes()[$column] ?? null;

            if ($id === null || $parent === static::class) {
                continue;
            }

            $owner = $parent::withoutGlobalScopes()->whereKey($id)->value('user_id');

            if ($owner !== null) {
                return (int) $owner;
            }
        }

        return null;
    }

    protected function guardOwnerReferences(): void
    {
        $ownerId = $this->getAttribute('user_id');

        if ($ownerId === null) {
            return;
        }

        $references = [
            'store_id' => Store::class,
            'google_ads_campaign_id' => GoogleAdsCampaign::class,
            'google_ads_account_id' => GoogleAdsAccount::class,
            'affiliate_network_id' => AffiliateNetwork::class,
            'email_template_id' => EmailTemplate::class,
            'gmail_account_id' => GmailAccount::class,
        ];

        $attributes = $this->getAttributes();

        foreach ($references as $column => $parent) {
            if (! array_key_exists($column, $attributes) || $attributes[$column] === null || ! $this->isDirty($column)) {
                continue;
            }

            $parentOwner = $parent::withoutGlobalScopes()->whereKey($attributes[$column])->value('user_id');

            if ($parentOwner !== null && (int) $parentOwner !== (int) $ownerId) {
                throw ValidationException::withMessages([
                    $column => 'Dữ liệu liên kết thuộc về người dùng khác.',
                ]);
            }
        }
    }
}
