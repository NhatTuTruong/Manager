<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\GoogleAdsAccount;
use App\Services\GoogleAdsApiClient;
use App\Support\Tenancy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class GoogleAdsOAuthController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        $settings = AppSetting::current();

        if (blank($settings->google_ads_client_id) || blank($settings->google_ads_client_secret) || blank($settings->google_ads_developer_token)) {
            return redirect('/google-ads-connection')->with('error', 'Lưu Developer token, Client ID và Client secret trước khi kết nối.');
        }

        $state = Str::random(40);
        $request->session()->put('google_ads_oauth_state', $state);

        $query = http_build_query([
            'client_id' => $settings->google_ads_client_id,
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => config('google-ads.oauth_scope'),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.$query);
    }

    public function callback(Request $request, GoogleAdsApiClient $api): RedirectResponse
    {
        if ($request->string('state')->toString() !== $request->session()->pull('google_ads_oauth_state')) {
            return redirect('/google-ads-connection')->with('error', 'Phiên kết nối Google Ads không hợp lệ. Thử lại.');
        }

        if ($request->filled('error')) {
            return redirect('/google-ads-connection')->with('error', 'Google từ chối kết nối: '.$request->string('error'));
        }

        $code = $request->string('code')->toString();

        if ($code === '') {
            return redirect('/google-ads-connection')->with('error', 'Google không trả về mã kết nối.');
        }

        $settings = AppSetting::current();

        try {
            $tokenResponse = Http::asForm()->timeout(30)->post('https://oauth2.googleapis.com/token', [
                'code' => $code,
                'client_id' => $settings->google_ads_client_id,
                'client_secret' => $settings->google_ads_client_secret,
                'redirect_uri' => $this->redirectUri(),
                'grant_type' => 'authorization_code',
            ]);

            $payload = $tokenResponse->json() ?? [];

            if (! $tokenResponse->successful() || blank($payload['refresh_token'] ?? null)) {
                throw new RuntimeException($payload['error_description'] ?? 'Không nhận được refresh token. Gỡ quyền ứng dụng rồi kết nối lại.');
            }

            $settings->forceFill([
                'google_ads_refresh_token' => $payload['refresh_token'],
                'google_ads_connected_at' => now(),
            ])->save();

            Tenancy::ownOnly(fn () => $this->importAccessibleAccounts($api, $settings));
        } catch (Throwable $exception) {
            return redirect('/google-ads-connection')->with('error', $exception->getMessage());
        }

        return redirect('/google-ads-connection')->with('success', 'Đã kết nối Google Ads. Bật Tự động trên tài khoản cần lấy dữ liệu, rồi Đồng bộ ngay.');
    }

    private function importAccessibleAccounts(GoogleAdsApiClient $api, AppSetting $settings): void
    {
        $ids = $api->listAccessibleCustomerIds();

        foreach ($ids as $digits) {
            try {
                $profile = $api->customerProfile($digits);
                $formatted = strlen($digits) === 10
                    ? substr($digits, 0, 3).'-'.substr($digits, 3, 3).'-'.substr($digits, 6)
                    : $digits;

                GoogleAdsAccount::query()->updateOrCreate(
                    ['customer_id' => $formatted, 'user_id' => Tenancy::id()],
                    [
                        'name' => $profile['name'],
                        'is_active' => true,
                    ],
                );
            } catch (Throwable) {
                GoogleAdsAccount::query()->firstOrCreate(
                    ['customer_id' => $digits, 'user_id' => Tenancy::id()],
                    ['name' => 'Google Ads '.$digits, 'is_active' => true],
                );
            }
        }

        if (count($ids) === 1 && blank($settings->google_ads_login_customer_id)) {
            $settings->forceFill(['google_ads_login_customer_id' => $ids[0]])->save();
        }
    }

    private function redirectUri(): string
    {
        return url('/google-ads/oauth/callback');
    }
}
