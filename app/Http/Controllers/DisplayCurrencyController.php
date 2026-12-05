<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Support\DisplayCurrency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DisplayCurrencyController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'currency' => ['required', 'string', Rule::in(array_keys(DisplayCurrency::OPTIONS))],
        ]);

        AppSetting::current()->update(['display_currency' => $validated['currency']]);
        DisplayCurrency::set($validated['currency']);

        return redirect()->back();
    }
}
