<?php

namespace App\Http\Controllers;

use App\Services\HeaderNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HeaderNotificationReadController extends Controller
{
    public function store(Request $request, HeaderNotificationService $notifications): RedirectResponse
    {
        $validated = $request->validate([
            'fingerprint' => ['required', 'string', 'size:64'],
        ]);

        $notifications->markAsRead($validated['fingerprint']);

        return redirect()->back();
    }

    public function storeAll(HeaderNotificationService $notifications): RedirectResponse
    {
        $notifications->markAllAsRead();

        return redirect()->back();
    }
}
