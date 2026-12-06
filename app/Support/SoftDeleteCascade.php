<?php

namespace App\Support;

use App\Models\AdCost;
use App\Models\AffiliateNetwork;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\EmployeeReport;
use App\Models\EmployeeTask;
use App\Models\EmployeeTaskStore;
use App\Models\GmailAccount;
use App\Models\GoogleAdsAccount;
use App\Models\GoogleAdsCampaign;
use App\Models\NotificationRead;
use App\Models\Payment;
use App\Models\Store;
use App\Models\StoreAssignment;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;

/**
 * Mirrors foreign-key delete rules so a soft delete hides the same rows a hard delete removed.
 * Child columns are left unchanged except where the database used to null them.
 */
final class SoftDeleteCascade
{
    public static function afterDelete(Model $model): void
    {
        if (method_exists($model, 'isForceDeleting') && $model->isForceDeleting()) {
            return;
        }

        match ($model::class) {
            Store::class => self::store($model),
            Payment::class => self::payment($model),
            GoogleAdsAccount::class => self::adsAccount($model),
            EmployeeTask::class => self::task($model),
            User::class => self::user($model),
            AffiliateNetwork::class => self::network($model),
            EmailTemplate::class => self::template($model),
            GmailAccount::class => self::mailbox($model),
            default => null,
        };
    }

    public static function afterRestore(Model $model): void
    {
        $deletedAt = $model->cascadeDeletedAt ?? null;

        if (! $deletedAt instanceof Carbon) {
            return;
        }

        match ($model::class) {
            Store::class => self::restoreStore($model, $deletedAt),
            Payment::class => self::restoreSince($model->periods(), $deletedAt),
            GoogleAdsAccount::class => self::restoreSince($model->campaigns(), $deletedAt),
            EmployeeTask::class => self::restoreSince(EmployeeTaskStore::query()->where('employee_task_id', $model->getKey()), $deletedAt),
            User::class => self::restoreUser($model, $deletedAt),
            default => null,
        };
    }

    private static function store(Store $store): void
    {
        $store->payments()->get()->each(fn (Payment $payment) => $payment->delete());
        $store->contacts()->delete();
        $store->commissions()->delete();
        $store->adCosts()->get()->each(fn (AdCost $cost) => $cost->delete());
        StoreAssignment::query()->where('store_id', $store->id)->delete();
        EmployeeTaskStore::query()->where('store_id', $store->id)->delete();
        GoogleAdsCampaign::query()->where('store_id', $store->id)->update(['store_id' => null]);
        EmailLog::query()->where('store_id', $store->id)->update(['store_id' => null]);
        EmployeeTask::query()->where('store_id', $store->id)->update(['store_id' => null]);
    }

    private static function payment(Payment $payment): void
    {
        $payment->periods()->delete();
    }

    private static function adsAccount(GoogleAdsAccount $account): void
    {
        $account->campaigns()->delete();
    }

    private static function task(EmployeeTask $task): void
    {
        EmployeeTaskStore::query()->where('employee_task_id', $task->id)->delete();
    }

    private static function user(User $user): void
    {
        foreach ([
            [WorkSchedule::class, 'user_id'],
            [WorkSchedule::class, 'assignee_user_id'],
            [StoreAssignment::class, 'user_id'],
            [StoreAssignment::class, 'assignee_user_id'],
            [EmployeeReport::class, 'user_id'],
            [EmployeeReport::class, 'assignee_user_id'],
            [NotificationRead::class, 'user_id'],
        ] as [$class, $column]) {
            $class::query()->where($column, $user->id)->delete();
        }

        EmployeeTask::query()->where('user_id', $user->id)->get()->each(fn (EmployeeTask $task) => $task->delete());
        EmployeeTask::query()->where('assignee_user_id', $user->id)->get()->each(fn (EmployeeTask $task) => $task->delete());
    }

    private static function network(AffiliateNetwork $network): void
    {
        Store::query()->where('affiliate_network_id', $network->id)->update(['affiliate_network_id' => null]);
    }

    private static function template(EmailTemplate $template): void
    {
        EmailLog::query()->where('email_template_id', $template->id)->update(['email_template_id' => null]);
    }

    private static function mailbox(GmailAccount $account): void
    {
        EmailLog::query()->where('gmail_account_id', $account->id)->update(['gmail_account_id' => null]);
    }

    private static function restoreStore(Store $store, Carbon $deletedAt): void
    {
        self::restoreSince($store->payments(), $deletedAt);
        self::restoreSince($store->contacts(), $deletedAt);
        self::restoreSince($store->commissions(), $deletedAt);
        self::restoreSince($store->adCosts(), $deletedAt);
        self::restoreSince(StoreAssignment::query()->where('store_id', $store->id), $deletedAt);
        self::restoreSince(EmployeeTaskStore::query()->where('store_id', $store->id), $deletedAt);
    }

    private static function restoreUser(User $user, Carbon $deletedAt): void
    {
        foreach ([
            [WorkSchedule::class, 'user_id'],
            [WorkSchedule::class, 'assignee_user_id'],
            [StoreAssignment::class, 'user_id'],
            [StoreAssignment::class, 'assignee_user_id'],
            [EmployeeReport::class, 'user_id'],
            [EmployeeReport::class, 'assignee_user_id'],
            [NotificationRead::class, 'user_id'],
        ] as [$class, $column]) {
            self::restoreSince($class::query()->where($column, $user->id), $deletedAt);
        }

        self::restoreSince(EmployeeTask::query()->where('user_id', $user->id), $deletedAt);
        self::restoreSince(EmployeeTask::query()->where('assignee_user_id', $user->id), $deletedAt);
    }

    private static function restoreSince(Builder|Relation $query, Carbon $deletedAt): void
    {
        $query->onlyTrashed()
            ->where('deleted_at', '>=', $deletedAt)
            ->get()
            ->each(fn (Model $record) => $record->restore());
    }
}
