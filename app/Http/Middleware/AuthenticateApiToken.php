<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Models\SyusrmasUser;
use App\Models\UserValidation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;


class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        //  $userCode = $this->normalizeToken($user->getAttribute('USERCODE') ?? $user->getAuthIdentifier() ?? '');

        $bearerToken = $this->extractToken($request);

        Log::info('Authenticating API token request', [
            'has_token' => $bearerToken !== null,
        ]);

        if (! $bearerToken) {
            Log::warning('API token auth failed: missing token', [
                'path' => $request->path(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $apiToken = ApiToken::query()
            ->whereRaw('UPPER(TRIM(TOKEN)) = ?', [$bearerToken])
            ->first();

        if (! $apiToken) {
            Log::warning('API token auth failed: token not found', [
                'path' => $request->path(),
                'token_tail' => substr($bearerToken, -8),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Invalid token.',
            ], 401);
        }

        $userCode = $apiToken->USERCODE ?? $apiToken->usercode;

        Log::info('API token resolved user code', [
            'path' => $request->path(),
            'usercode' => $userCode,
            'raw_value' => $apiToken->getAttribute('USERCODE'),
        ]);

        // Normalize: uppercase, trim, and remove leading zeros
        $normalizedUserCode = strtoupper(trim((string) $userCode));
        $normalizedUserCodeNoLeadingZeros = ltrim($normalizedUserCode, '0') ?: '0';

        $user = SyusrmasUser::query()
            ->where(function ($query) use ($normalizedUserCode, $normalizedUserCodeNoLeadingZeros) {
                $query->whereRaw('UPPER(TRIM(USERCODE)) = ?', [$normalizedUserCode])
                    ->orWhereRaw('LTRIM(UPPER(TRIM(USERCODE)), \'0\') = ?', [$normalizedUserCodeNoLeadingZeros]);
            })
            ->first();

        if (! $user) {
            Log::warning('API token auth failed: user not found for token', [
                'path' => $request->path(),
                'usercode' => $userCode,
                'normalized' => $normalizedUserCode,
                'normalized_no_leading_zeros' => $normalizedUserCodeNoLeadingZeros,
                'token_tail' => substr((string) $apiToken->TOKEN, -8),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'User not found for token.',
            ], 401);
        }

        // Check USER_VALIDATION table for active status
        // Try multiple formats to handle different storage patterns
        $validation = UserValidation::query()
            ->where(function ($query) use ($normalizedUserCode, $normalizedUserCodeNoLeadingZeros) {
                $query->whereRaw('UPPER(TRIM(USERCODE)) = ?', [$normalizedUserCode])
                    ->orWhereRaw('LTRIM(UPPER(TRIM(USERCODE)), \'0\') = ?', [$normalizedUserCodeNoLeadingZeros]);
            })
            ->first();

        if (! $validation) {
            Log::warning('API token auth failed: validation record not found', [
                'path' => $request->path(),
                'usercode' => $userCode,
                'normalized' => $normalizedUserCode,
                'normalized_no_leading_zeros' => $normalizedUserCodeNoLeadingZeros,
                'token_tail' => substr((string) $apiToken->TOKEN, -8),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'User is not registered in validation system.',
            ], 401);
        }

        if (strtoupper(trim((string) $validation->status)) !== 'ACT') {
            Log::warning('API token auth failed: user account not active', [
                'path' => $request->path(),
                'usercode' => $userCode,
                'validation_status' => $validation->status,
                'validation_status_normalized' => strtoupper(trim((string) $validation->status)),
                'token_tail' => substr((string) $apiToken->TOKEN, -8),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'User account is not active.',
            ], 401);
        }

        $request->attributes->set('api_token', $apiToken);
        $request->setUserResolver(fn () => $user);
        Auth::setUser($user);

        return $next($request);
    }

    private function extractToken(Request $request): ?string
    {
        $sessionToken = null;
        $cookieToken = $request->cookie('salary_api_token');

        if ($request->hasSession()) {
            $sessionToken = $request->session()->get('salary_api_token');
        }
 
        $candidates = [
            $request->bearerToken(),
            $sessionToken,
            $cookieToken,
            $request->header('Authorization'),
            $request->header('X-Authorization'),
            $request->header('token'),
            $request->header('access_token'),
            $request->server('HTTP_AUTHORIZATION'),
            $request->server('REDIRECT_HTTP_AUTHORIZATION'),
            $request->input('token'),
            $request->input('access_token'),
        ];

        foreach ($candidates as $candidate) {
            if (! is_string($candidate)) {
                continue;
            }

            $normalized = $this->normalizeToken($this->parseAuthorizationHeader($candidate));

            if ($normalized !== null) {
                return $normalized;
            }
        }

        return null;
    }

    private function parseAuthorizationHeader(string $value): string
    {
        $raw = trim($value);

        if (preg_match('/^(bearer|token)\s+(.+)$/i', $raw, $matches) === 1) {
            $raw = $matches[2];
        } elseif (preg_match('/^(bearer|token)([^\s].+)$/i', $raw, $matches) === 1) {
            $raw = $matches[2];
        }

        return trim($raw, " \t\n\r\0\x0B\"'");
    }

    private function normalizeToken(mixed $value): ?string
    {
        $normalized = strtoupper(trim((string) $value));

        if (in_array($normalized, ['NULL', 'UNDEFINED', 'NAN'], true)) {
            return null;
        }

        return $normalized === '' ? null : $normalized;
    }
}
