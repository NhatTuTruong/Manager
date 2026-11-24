<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum EmailProvider: string implements HasLabel
{
    case Gmail = 'gmail';
    case Mail = 'mail';

    public function getLabel(): string
    {
        return match ($this) {
            self::Gmail => 'Gmail SMTP',
            self::Mail => 'Mail server',
        };
    }
}
