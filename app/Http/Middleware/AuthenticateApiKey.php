<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Authorization: Bearer hova_..." anahtarıyla kimlik doğrulama. Anahtar iptal
 * edilmemiş, hesap etkin ve API eklentisi aktif olmalı.
 */
class AuthenticateApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->bearerToken();

        if ($token === '' || ! str_starts_with($token, ApiKey::PREFIX)) {
            return self::error('unauthenticated', __('api.errors.unauthenticated'), 401);
        }

        $key = ApiKey::query()->where('token_hash', ApiKey::hash($token))->whereNull('revoked_at')->with('user')->first();
        $user = $key?->user;

        if ($user === null || ! $user->canSignIn()) {
            return self::error('unauthenticated', __('api.errors.unauthenticated'), 401);
        }

        if (! $user->hasApiAccess()) {
            return self::error('api_inactive', __('api.errors.inactive'), 403);
        }

        if ($key->last_used_at === null || $key->last_used_at->lt(now()->subMinutes(5))) {
            $key->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        Auth::setUser($user);
        $request->attributes->set('api_key', $key);

        return $next($request);
    }

    public static function error(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message]], $status);
    }
}
