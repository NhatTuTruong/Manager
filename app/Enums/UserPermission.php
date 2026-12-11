<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum UserPermission: string implements HasLabel
{
    case Stores = 'stores';
    case AffiliateNetworks = 'affiliate_networks';
    case Commissions = 'commissions';
    case Payments = 'payments';
    case GoogleAdsAccounts = 'google_ads_accounts';
    case GoogleAdsCampaigns = 'google_ads_campaigns';
    case AdCosts = 'ad_costs';
    case EmailTemplates = 'email_templates';
    case EmailLogs = 'email_logs';
    case DataImports = 'data_imports';
    case ProfitLoss = 'profit_loss';
    case NoOrders = 'no_orders';
    case Reports = 'reports';
    case PaymentCalendar = 'payment_calendar';
    case Hr = 'hr';
    case GmailConnection = 'gmail_connection';
    case GoogleAdsConnection = 'google_ads_connection';
    case Settings = 'settings';

    public function getLabel(): string
    {
        return match ($this) {
            self::PaymentCalendar => 'Lịch thanh toán',
            self::Hr => 'Nhân sự',
            self::GmailConnection => 'Kết nối Gmail',
            self::GoogleAdsConnection => 'Kết nối Google Ads',
            self::Settings => 'Cài đặt',
            self::ProfitLoss => 'Doanh thu',
            self::NoOrders => 'Theo dõi Store',
            self::Reports => 'Báo cáo',
            self::Stores => 'Store',
            self::AffiliateNetworks => 'Mạng lưới Affiliate',
            self::Commissions => 'Hoa hồng',
            self::Payments => 'Thanh toán',
            self::GoogleAdsAccounts => 'Tài khoản Google Ads',
            self::GoogleAdsCampaigns => 'Chiến dịch',
            self::AdCosts => 'Chi phí Ads',
            self::EmailTemplates => 'Mẫu email',
            self::EmailLogs => 'Lịch sử email',
            self::DataImports => 'Nhập dữ liệu',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $permission): array => [
            $permission->value => $permission->getLabel(),
        ])->all();
    }
}
