<?php

namespace App\Filament\Auth;

use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;

class Login extends BaseLogin
{
    protected static string $layout = 'filament.layouts.auth';

    protected string $view = 'filament.auth.login';

    /**
     * @var array<string, mixed>
     */
    protected array $extraBodyAttributes = [
        'class' => 'aff-auth-body',
    ];

    public function getMaxWidth(): Width|string|null
    {
        return Width::Full;
    }

    public function hasLogo(): bool
    {
        return false;
    }

    public function getHeading(): string|Htmlable|null
    {
        return 'Đăng nhập';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Quản lý Store, hoa hồng và hiệu quả Ads tại một nơi.';
    }
}
