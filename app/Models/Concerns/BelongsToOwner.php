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
 * Shared workspace: business records are visible to every signed-in user.
 * New records still store the creator in user_id (for traceability), and links
 * between business records are unrestricted. Only personal models (settings,
 * exchange rates, mailboxes) stay private per user and keep strict owner guards.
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
        // Workspace chung: bản ghi kinh doanh vẫn lưu user_id người tạo (để biết ai tạo),
        // nhưng không chặn liên kết chéo giữa các owner. Chỉ model personal (Cài đặt,
        // Tiền tệ, Gmail) giữ ràng buộc owner nghiêm ngặt.
        if (static::isPersonalToOwner()) {
            $this->assignPersonalOwner();

            return;
        }

        if (! $this->exists && $this->getAttribute('user_id') === null) {
            $this->setAttribute('user_id', $this->inheritedOwnerId() ?? Tenancy::id());
        }
    }

    protected function assignPersonalOwner(): void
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
            'google_ads_campaign_id' => GoogleAdsCampaign::class,
            'google_ads_account_id' => GoogleAdsAccount::class,
            'store_id' => Store::class,
        ];

        foreach ($parents as $column => $parent) {
            $id = $this->getAttributes()[$column] ?? null;

            if ($id === null || $parent === static::class) {
                continue;
            }

            $owner = $parent::withoutGlobalScope(OwnerScope::class)->whereKey($id)->value('user_id');

            if ($owner !== null) {
                return (int) $owner;
            }
        }

        return null;
    }

    protected function guardOwnerReferences(): void
    {
        if (! Tenancy::viewsAll() && Tenancy::id() !== null) {
            if ($this instanceof GoogleAdsAccount && $this->exists && (int) $this->getOriginal('user_id') !== Tenancy::id()) {
                throw ValidationException::withMessages(['user_id' => 'Tài khoản Google Ads thuộc về nhân viên khác.']);
            }

            foreach (['google_ads_account_id' => GoogleAdsAccount::class, 'google_ads_campaign_id' => GoogleAdsCampaign::class] as $column => $parent) {
                $id = $this->getAttribute($column);

                if ($id !== null && ! $parent::query()->whereKey($id)->exists()) {
                    throw ValidationException::withMessages([$column => 'Bạn không có quyền sử dụng tài khoản Google Ads này.']);
                }
            }
        }

        // Workspace chung: bản ghi kinh doanh được liên kết tự do. Chỉ model personal
        // mới chặn liên kết tới dữ liệu của user khác.
        if (! static::isPersonalToOwner()) {
            return;
        }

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

            $parentOwner = $parent::withoutGlobalScope(OwnerScope::class)->whereKey($attributes[$column])->value('user_id');

            if ($parentOwner !== null && (int) $parentOwner !== (int) $ownerId) {
                throw ValidationException::withMessages([
                    $column => 'Dữ liệu liên kết thuộc về người dùng khác.',
                ]);
            }
        }
    }
}
