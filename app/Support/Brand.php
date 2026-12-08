<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

class Brand
{
    public static function name(): string
    {
        return (string) config('app.name');
    }

    public static function logo(): HtmlString
    {
        $src = e(asset('logo/logo.svg'));
        $name = e(self::name());

        return new HtmlString(<<<HTML
            <span style="display:flex;align-items:center;gap:10px;height:36px">
                <img src="{$src}" alt="" width="36" height="36" style="display:block;height:36px;width:36px;object-fit:cover;object-position:center;flex:none">
                <span class="aff-brand-name" style="font-size:15px;font-weight:800;letter-spacing:-.03em;white-space:nowrap">{$name}</span>
            </span>
            HTML);
    }
}
