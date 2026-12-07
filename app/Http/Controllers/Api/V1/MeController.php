<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $api = $user->apiSubscriptions()->getQuery()->reorder()->active()->orderByDesc('current_period_end')->first();

        return response()->json(['data' => [
            'id' => $user->ulid,
            'name' => $user->name,
            'account_type' => $user->account_type?->value,
            'api_access' => [
                'active' => true,
                'current_period_end' => $api?->current_period_end?->toIso8601String(),
                'cancel_at_period_end' => (bool) $api?->cancel_at_period_end,
            ],
        ]]);
    }
}
