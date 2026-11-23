<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

class Brand
{
    public static function logo(): HtmlString
    {
        return new HtmlString(<<<'HTML'
            <span style="display:flex;align-items:center;gap:10px;height:36px">
                <span style="display:flex;height:36px;width:36px;flex:none;align-items:center;justify-content:center;border-radius:12px;background:#2dd4bf;color:#042f2e">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M4 16.5 12 4l8 12.5" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M7.5 16.5h9" stroke-linecap="round"/>
                        <circle cx="12" cy="18.5" r="1.4" fill="currentColor" stroke="none"/>
                    </svg>
                </span>
                <span class="aff-brand-name" style="font-size:15px;font-weight:800;letter-spacing:-.03em;white-space:nowrap">AFF Manager</span>
            </span>
        HTML);
    }
}
