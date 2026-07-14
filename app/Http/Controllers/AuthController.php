<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Services\AuthenticationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AuthController extends Controller
{
    public function __construct(private AuthenticationService $authService) {}

    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);
        // dd($credentials);
        $apiRequest = $request->is('api/*') || $request->expectsJson();

        try {
            $user = $this->authService->authenticate(
                $credentials['username'],
                $credentials['password']
            );

            $userCode = $this->normalizeToken($user->getAttribute('USERCODE') ?? $user->getAuthIdentifier() ?? $credentials['username'] ?? '');
            if ($userCode === null) {
                throw new \Exception('Cannot issue API token: empty user code');
            }

            $tokenData = $this->issueApiToken($userCode);

            if ($apiRequest) {
                return response()->json([
                    'status' => true,
                    'message' => 'Login successful.',
                    'token_type' => 'Bearer',
                    'access_token' => $tokenData['plain_text_token'],
                    'created_at' => optional($tokenData['created_at'])->toDateTimeString(),
                    'user' => $user,
                ]);
            }

            Auth::login($user, $request->boolean('remember'));
            $request->session()->put('salary_api_token', $this->normalizeToken($tokenData['plain_text_token']));
            $request->session()->regenerate();

            return redirect()
                ->route('dashboard')
                ->withCookie(cookie(
                    'salary_api_token',
                    $this->normalizeToken($tokenData['plain_text_token']),
                    120,
                    null,
                    null,
                    false,
                    false,
                    false,
                    'Lax'
                ));
        } catch (\Exception $e) {
            if ($apiRequest) {
                return response()->json([
                    'status' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()
                ->withErrors(['login' => $e->getMessage()])
                ->onlyInput('username');
        }
    }

    public function me(Request $request)
    {
        $user = $request->user();

        $apiToken = $request->attributes->get('api_token');

        if (! $apiToken && $user) {
            $userCode = $this->normalizeToken($user->getAttribute('USERCODE') ?? $user->getAuthIdentifier() ?? '');

            if ($userCode !== null) {
                $apiToken = ApiToken::query()
                    ->whereRaw('UPPER(TRIM(USERCODE)) = ?', [$userCode])
                    ->first();
            }
        }

        return response()->json([
            'status' => true,
            'token' => $apiToken?->TOKEN,
            'user' => $user,
        ]);
    }

    public function token(Request $request)
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'status' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $userCode = $this->normalizeToken($user->getAttribute('USERCODE') ?? $user->getAuthIdentifier() ?? '');

        if ($userCode === null) {
            return response()->json([
                'status' => false,
                'message' => 'User code not found.',
            ], 422);
        }

        $apiToken = ApiToken::query()
            ->whereRaw('UPPER(TRIM(USERCODE)) = ?', [$userCode])
            ->first();
// dd($apiToken);
        if (! $apiToken) {
            return response()->json([
                'status' => false,
                'message' => 'Token not found for authenticated user.',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'token' => $apiToken->TOKEN,
            'usercode' => $userCode,
        ]);
    }

    public function apiLogout(Request $request)
    {
        $apiToken = $request->attributes->get('api_token');

        if ($apiToken) {
            $apiToken->delete();
        }

        return response()->json([
            'status' => true,
            'message' => 'Logged out successfully.',
        ]);
    }

    public function dashboard()
    {
        return view('dashboard');
    }

    public function logout(Request $request)
    {
        $sessionToken = $request->session()->pull('salary_api_token');

        if ($sessionToken) {
            ApiToken::query()
                ->whereRaw('UPPER(TRIM(TOKEN)) = ?', [$this->normalizeToken($sessionToken)])
                ->delete();
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function issueApiToken(string $userCode): array
    {
        if (trim((string) $userCode) === '') {
            throw new \Exception('Cannot issue API token: empty user code');
        }

        $normalizedUserCode = $this->normalizeToken($userCode);

        if ($normalizedUserCode === null) {
            throw new \Exception('Cannot issue API token: empty user code');
        }

        $plainTextToken = strtoupper(bin2hex(random_bytes(16)));

        ApiToken::query()
            ->where('USERCODE', $normalizedUserCode)
            ->delete();

        ApiToken::query()->create([
            'USERCODE' => $normalizedUserCode,
            'TOKEN' => $plainTextToken,
            'CREATED_AT' => now(),
        ]);

        Log::info('API token issued', [
            'usercode' => $normalizedUserCode,
            'token_tail' => substr($plainTextToken, -8),
        ]);

        return [
            'plain_text_token' => $plainTextToken,
            'created_at' => now(),
        ];
    }

    private function normalizeToken(mixed $value): ?string
    {
        $normalized = strtoupper(trim((string) $value));

        return $normalized === '' ? null : $normalized;
    }
}