<?php

namespace App\Services;

use App\Models\AdCost;
use App\Models\GoogleAdsCampaign;
use App\Models\Scopes\OwnerScope;
use App\Support\Tenancy;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Month closing is per user: each user closes and reopens only their own Ads costs.
 */
class AdCostArchiveService
{
    public function close(string $month): int
    {
        if ($month >= now()->format('Y-m')) {
            throw new DomainException('Chỉ có thể chốt tháng đã kết thúc.');
        }

        $userId = $this->currentOwnerId();

        return DB::transaction(function () use ($month, $userId): int {
            $state = $this->lockMonth($month, $userId);

            if ($state->closed_at !== null) {
                throw new DomainException('Tháng này đã được chốt.');
            }

            $version = $state->version + 1;
            $recordedAt = now();
            $from = Carbon::createFromFormat('!Y-m', $month);
            $count = 0;

            AdCost::query()
                ->with(['store', 'campaign.account'])
                ->where('user_id', $userId)
                ->whereDate('period_date', '>=', $from->toDateString())
                ->whereDate('period_date', '<=', $from->copy()->endOfMonth()->toDateString())
                ->chunkById(250, function ($costs) use ($month, $version, $recordedAt, $userId, &$count): void {
                    $entries = $costs->map(fn (AdCost $cost): array => [
                        'user_id' => $userId,
                        'month' => $month,
                        'version' => $version,
                        'recorded_at' => $recordedAt,
                        'data' => $this->encode($this->snapshot($cost)),
                    ]);

                    DB::table('ad_cost_archives')->insert($entries->all());
                    $count += $entries->count();
                });

            if ($count === 0) {
                throw new DomainException('Không có chi phí để chốt trong tháng này.');
            }

            $this->months($userId)->where('month', $month)->update([
                'version' => $version,
                'closed_at' => $recordedAt,
            ]);

            return $count;
        }, 3);
    }

    public function reopen(string $month): void
    {
        $userId = $this->currentOwnerId();

        DB::transaction(function () use ($month, $userId): void {
            if ($this->lockMonth($month, $userId)->closed_at === null) {
                throw new DomainException('Tháng này chưa được chốt.');
            }

            $this->months($userId)->where('month', $month)->update(['closed_at' => null]);
        }, 3);
    }

    public function lockForChanges(string $month, ?int $userId = null): bool
    {
        return $this->lockMonth($month, $userId ?? $this->currentOwnerId())->closed_at !== null;
    }

    public function isClosed(string $month, ?int $userId = null): bool
    {
        return $this->months($userId ?? Tenancy::id())
            ->where('month', $month)
            ->whereNotNull('closed_at')
            ->exists();
    }

    /** Sub-query of closed months for one owner, for whereIn() filters. */
    public function closedMonthsQuery(?int $userId): Builder
    {
        return $this->months($userId)->whereNotNull('closed_at')->select('month');
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return 'saved'|'closed'|'zero_cost'
     */
    public function importCost(int $campaignId, string $date, array $attributes): string
    {
        $userId = GoogleAdsCampaign::withTrashed()->withoutGlobalScope(OwnerScope::class)->whereKey($campaignId)->value('user_id');
        $userId = $userId === null ? null : (int) $userId;

        return DB::transaction(function () use ($campaignId, $date, $attributes, $userId): string {
            $month = substr($date, 0, 7);

            if (app(FinanceMonthService::class)->isClosed($month) || $this->lockMonth($month, $userId)->closed_at !== null) {
                return 'closed';
            }

            $cost = AdCost::withTrashed()
                ->where('google_ads_campaign_id', $campaignId)
                ->whereDate('period_date', $date)
                ->first() ?? new AdCost([
                    'google_ads_campaign_id' => $campaignId,
                    'period_date' => $date,
                ]);

            if ($cost->exists && (float) $cost->cost > 0 && (float) $attributes['cost'] === 0.0) {
                return 'zero_cost';
            }

            if ($cost->exists && $cost->trashed()) {
                $cost->restore();
            }

            $previous = $cost->exists ? clone $cost : null;
            $cost->fill($attributes)->save();

            if ($previous !== null && array_diff_key($cost->getChanges(), ['updated_at' => true]) !== []) {
                DB::table('ad_cost_archives')->insert([
                    'user_id' => $userId,
                    'month' => $month,
                    'version' => null,
                    'recorded_at' => now(),
                    'data' => $this->encode($this->snapshot($previous)),
                ]);
            }

            if ((float) $cost->cost > 0 && $cost->store && ! $cost->store->has_running_ads) {
                $cost->store->forceFill(['has_running_ads' => true])->save();
            }

            return 'saved';
        }, 3);
    }

    public function download(string $month): StreamedResponse
    {
        $entries = DB::table('ad_cost_archives')
            ->where('user_id', $this->currentOwnerId())
            ->where('month', $month);

        if (! $entries->exists()) {
            throw new DomainException('Tháng này chưa có bản chốt hoặc lịch sử đồng bộ.');
        }

        return response()->streamDownload(function () use ($entries, $month): void {
            foreach ($entries->lazyById() as $entry) {
                echo $this->encode([
                    'month' => $month,
                    'type' => $entry->version === null ? 'before_update' : 'monthly_snapshot',
                    'version' => $entry->version,
                    'recorded_at' => $entry->recorded_at,
                    'data' => json_decode($entry->data, true, flags: JSON_THROW_ON_ERROR),
                ])."\n";
            }
        }, "chi-phi-ads-{$month}.jsonl", ['Content-Type' => 'application/x-ndjson']);
    }

    private function lockMonth(string $month, ?int $userId): stdClass
    {
        DB::table('ad_cost_months')->insertOrIgnore(['user_id' => $userId, 'month' => $month]);

        return $this->months($userId)->where('month', $month)->lockForUpdate()->first();
    }

    private function months(?int $userId): Builder
    {
        return DB::table('ad_cost_months')->when(
            $userId === null,
            fn (Builder $query) => $query->whereNull('user_id'),
            fn (Builder $query) => $query->where('user_id', $userId),
        );
    }

    private function currentOwnerId(): int
    {
        return Tenancy::id() ?? throw new DomainException('Không xác định được người dùng hiện tại.');
    }

    /** @return array<string, mixed> */
    private function snapshot(AdCost $cost): array
    {
        return [
            ...$cost->getAttributes(),
            'store_name' => $cost->store?->name,
            'campaign_name' => $cost->campaign?->name,
            'external_campaign_id' => $cost->campaign?->external_campaign_id,
            'customer_id' => $cost->campaign?->account?->customer_id,
            'account_name' => $cost->campaign?->account?->name,
        ];
    }

    /** @param array<string, mixed> $data */
    private function encode(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
