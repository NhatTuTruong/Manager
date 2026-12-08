<?php

namespace Database\Seeders;

use App\Enums\AdCostSource;
use App\Enums\CommissionStatus;
use App\Enums\ContactType;
use App\Enums\PaymentMethod;
use App\Enums\StoreStatus;
use App\Models\AdCost;
use App\Models\AffiliateNetwork;
use App\Models\AppSetting;
use App\Models\Commission;
use App\Models\Currency;
use App\Models\EmailTemplate;
use App\Models\GoogleAdsAccount;
use App\Models\GoogleAdsCampaign;
use App\Models\Payment;
use App\Models\Store;
use App\Models\StoreContact;
use App\Services\StoreEvaluator;
use App\Support\Brand;
use Illuminate\Database\Seeder;

class AffManagerSeeder extends Seeder
{
    public function run(): void
    {
        AppSetting::current()->update([
            'loss_warning_usd' => 50,
            'loss_stop_usd' => 100,
            'roi_scale_up_percent' => 50,
            'no_order_warning_days' => 30,
            'ads_spend_warning_usd' => 10,
            'ads_spend_warning_vnd' => 250000,
            'pending_commission_overdue_days' => 14,
            'base_currency' => 'USD',
            'reminder_days' => [15, 30],
            'reminder_send_time' => '08:00:00',
            'auto_reminders_enabled' => false,
            'display_currency' => 'USD',
            'table_records_per_page' => 50,
        ]);

        foreach ([
            ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'usd_rate' => 1],
            ['code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'usd_rate' => 1.08],
            ['code' => 'GBP', 'name' => 'British Pound', 'symbol' => '£', 'usd_rate' => 1.27],
            ['code' => 'CAD', 'name' => 'Canadian Dollar', 'symbol' => 'C$', 'usd_rate' => 0.72],
            ['code' => 'VND', 'name' => 'Vietnamese Dong', 'symbol' => '₫', 'usd_rate' => 0.000038],
        ] as $currency) {
            Currency::query()->updateOrCreate(['code' => $currency['code']], $currency);
        }

        $networks = collect(['Impact', 'CJ', 'GoAffPro', 'ShareASale', 'Awin'])
            ->mapWithKeys(fn (string $name) => [
                $name => AffiliateNetwork::query()->updateOrCreate(
                    ['name' => $name],
                    ['website' => 'https://'.strtolower($name).'.com', 'is_active' => true],
                ),
            ]);

        $appName = Brand::name();

        EmailTemplate::query()->updateOrCreate(
            ['name' => 'Nhắc thanh toán hoa hồng'],
            [
                'type' => 'payment_reminder',
                'is_default' => true,
                'subject' => 'Payment reminder — {{store_name}} unpaid commissions {{unpaid_amount}}',
                'body' => <<<TXT
Hello,

This is a friendly reminder regarding unpaid affiliate commissions for {{store_name}}.

Total commissions: {{total_commission}}
Already paid: {{paid_amount}}
Outstanding balance: {{unpaid_amount}}
Expected payment date: {{next_payment_date}} (Net {{payment_term_days}})

Please confirm the payment status or the expected transfer date.

Thank you,
{$appName}
TXT,
            ],
        );

        $adsAccount = GoogleAdsAccount::query()->updateOrCreate(
            ['name' => 'AFF Manager MCC'],
            ['customer_id' => '123-456-7890', 'is_active' => true],
        );

        $stores = [
            [
                'name' => 'SofaBaton',
                'website' => 'https://sofabaton.com',
                'network' => 'Impact',
                'rate' => 15,
                'term' => 30,
                'status' => StoreStatus::Active,
                'ads' => true,
                'next' => now()->addDays(8),
                'last_order' => now()->subDays(3),
                'email' => 'aff@sofabaton.com',
            ],
            [
                'name' => 'Reytel',
                'website' => 'https://reytel.com',
                'network' => 'CJ',
                'rate' => 12,
                'term' => 30,
                'status' => StoreStatus::Active,
                'ads' => true,
                'next' => now()->addDays(3),
                'last_order' => now()->subDays(5),
                'email' => 'partners@reytel.com',
            ],
            [
                'name' => 'Ufree',
                'website' => 'https://ufree.com',
                'network' => 'GoAffPro',
                'rate' => 20,
                'term' => 45,
                'status' => StoreStatus::Active,
                'ads' => true,
                'next' => now()->subDays(4),
                'last_order' => now()->subDays(10),
                'email' => 'affiliates@ufree.com',
            ],
            [
                'name' => 'Pet Passion',
                'website' => 'https://petpassion.com',
                'network' => 'Impact',
                'rate' => 10,
                'term' => 30,
                'status' => StoreStatus::Active,
                'ads' => true,
                'next' => now()->addDays(20),
                'last_order' => now()->subDays(12),
                'email' => 'aff@petpassion.com',
            ],
            [
                'name' => 'Kinguin',
                'website' => 'https://kinguin.net',
                'network' => 'ShareASale',
                'rate' => 8,
                'term' => 60,
                'status' => StoreStatus::Testing,
                'ads' => true,
                'next' => null,
                'last_order' => null,
                'email' => 'hello@kinguin.net',
            ],
            [
                'name' => 'Voisson',
                'website' => 'https://voisson.com',
                'network' => 'Awin',
                'rate' => 10,
                'term' => 30,
                'status' => StoreStatus::Paused,
                'ads' => false,
                'next' => now()->subDays(20),
                'last_order' => now()->subDays(40),
                'email' => 'aff@voisson.com',
            ],
        ];

        $created = [];

        foreach ($stores as $item) {
            $store = Store::query()->updateOrCreate(
                ['name' => $item['name']],
                [
                    'website' => $item['website'],
                    'affiliate_link' => $item['website'].'?aff=affmanager',
                    'affiliate_network_id' => $networks[$item['network']]->id,
                    'registration_email' => $item['email'],
                    'login_username' => strtolower($item['name']).'_aff',
                    'login_password' => 'demo-password',
                    'commission_rate' => $item['rate'],
                    'payment_term_days' => $item['term'],
                    'currency' => 'USD',
                    'status' => $item['status'],
                    'payment_method' => PaymentMethod::Paypal,
                    'next_payment_date' => $item['next'],
                    'first_order_at' => $item['last_order'] ? now()->subMonths(4) : null,
                    'last_order_at' => $item['last_order'],
                    'has_running_ads' => $item['ads'],
                    'auto_reminder_enabled' => true,
                    'reminder_day_1' => 15,
                    'reminder_day_2' => 30,
                    'reminder_day_3' => 5,
                ],
            );

            StoreContact::query()->updateOrCreate(
                ['store_id' => $store->id, 'email' => $item['email']],
                ['type' => ContactType::PaymentSupport, 'name' => $item['name'].' Finance'],
            );

            if ($item['ads']) {
                GoogleAdsCampaign::query()->updateOrCreate(
                    ['name' => $item['name'].' US'],
                    [
                        'google_ads_account_id' => $adsAccount->id,
                        'store_id' => $store->id,
                        'external_campaign_id' => (string) random_int(100000, 999999),
                        'status' => 'enabled',
                        'allocation_percent' => 100,
                    ],
                );
            }

            $created[$item['name']] = $store;
        }

        $this->seedFinancials($created['SofaBaton'], [
            'commissions' => [90, 80, 90, 90],
            'paid' => [300],
            'ads' => [50, 50, 50, 50],
            'clicks' => 1500,
        ]);

        $this->seedFinancials($created['Reytel'], [
            'commissions' => [70, 80, 70, 80],
            'paid' => [100],
            'ads' => [40, 45, 40, 45],
            'clicks' => 900,
        ]);

        $this->seedFinancials($created['Ufree'], [
            'commissions' => [40, 50, 50, 60],
            'paid' => [],
            'ads' => [20, 25, 25, 30],
            'clicks' => 600,
        ]);

        $this->seedFinancials($created['Pet Passion'], [
            'commissions' => [20, 25, 25, 30],
            'paid' => [150],
            'ads' => [70, 80, 70, 80],
            'clicks' => 1200,
        ]);

        $this->seedFinancials($created['Kinguin'], [
            'commissions' => [],
            'paid' => [],
            'ads' => [20, 20, 15, 15],
            'clicks' => 400,
        ]);

        $this->seedFinancials($created['Voisson'], [
            'commissions' => [40, 30, 0, 0],
            'paid' => [40],
            'ads' => [0, 0, 0, 0],
            'clicks' => 0,
        ]);

        app(StoreEvaluator::class)->refreshAll();
    }

    /**
     * @param  array{commissions: list<float>, paid: list<float>, ads: list<float>, clicks: int}  $plan
     */
    private function seedFinancials(Store $store, array $plan): void
    {
        $store->commissions()->delete();
        $store->payments()->delete();
        $store->adCosts()->delete();

        foreach ($plan['commissions'] as $index => $amount) {
            if ($amount <= 0) {
                continue;
            }

            $date = now()->startOfMonth()->subMonths(3 - $index)->addDays(8);

            Commission::query()->create([
                'store_id' => $store->id,
                'occurred_on' => $date,
                'amount' => $amount,
                'currency' => 'USD',
                'status' => $index < 2 ? CommissionStatus::Paid : CommissionStatus::Approved,
                'order_reference' => strtoupper($store->name).'-'.$date->format('Ym'),
            ]);
        }

        foreach ($plan['paid'] as $index => $amount) {
            Payment::query()->create([
                'store_id' => $store->id,
                'paid_on' => now()->subMonths(count($plan['paid']) - $index)->addDays(12),
                'amount' => $amount,
                'currency' => 'USD',
                'method' => PaymentMethod::Paypal,
                'reference' => 'PAY-'.$store->id.'-'.$index,
            ]);
        }

        foreach ($plan['ads'] as $index => $amount) {
            if ($amount <= 0) {
                continue;
            }

            $date = now()->startOfMonth()->subMonths(3 - $index)->addDays(1);
            $clicks = (int) round($plan['clicks'] / max(count($plan['ads']), 1));

            AdCost::query()->create([
                'store_id' => $store->id,
                'period_date' => $date,
                'source' => AdCostSource::Manual,
                'cost' => $amount,
                'currency' => 'USD',
                'impressions' => $clicks * 12,
                'clicks' => $clicks,
                'conversions' => (int) round($clicks * 0.03),
                'conversion_value' => $amount * 1.4,
            ]);
        }
    }
}
