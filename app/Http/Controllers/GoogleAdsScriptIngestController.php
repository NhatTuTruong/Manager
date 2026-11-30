<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Services\GoogleAdsScriptIngestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GoogleAdsScriptIngestController extends Controller
{
    public function __invoke(Request $request, GoogleAdsScriptIngestService $ingest): JsonResponse
    {
        /** Dữ liệu Script thuộc về nhân viên sở hữu khóa kết nối. */
        $ownerId = AppSetting::ownerOfScriptSecret((string) $request->header('X-Api-Secret', ''));

        if ($ownerId === null) {
            return response()->json(['ok' => false, 'message' => 'Khóa bí mật không hợp lệ.'], 401);
        }

        $payload = $request->validate([
            'customer_id' => ['required', 'string', 'regex:/^[\d\s-]{6,20}$/'],
            'account_name' => ['nullable', 'string', 'max:255'],
            'currency' => ['nullable', 'string', 'size:3'],
            'campaigns' => ['sometimes', 'array', 'max:50000'],
            'campaigns.*' => ['array'],
            'rows' => ['present', 'array', 'max:50000'],
            'rows.*' => ['array'],
        ]);

        $result = \App\Support\Tenancy::runAs($ownerId, fn (): array => $ingest->ingest($payload));

        return response()->json(['ok' => true, ...$result]);
    }
}
