<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateMobileToken
{
    /**
     * Authenticate mobile API requests using a hashed Bearer token.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if (!$token) {
            return response()->json([
                'message' => 'Unauthenticated. Missing Bearer token.',
            ], 401);
        }

        $user = User::withoutGlobalScopes()
            ->with(['tenant', 'branch'])
            ->where('mobile_api_token', hash('sha256', $token))
            ->first();

        if (!$user) {
            return response()->json([
                'message' => 'Invalid or expired session token. Please sign in again.',
            ], 401);
        }

        if ($user->role !== 'superadmin' && $user->tenant && $user->tenant->subscription_status === 'suspended') {
            return response()->json([
                'message' => 'Your organization account is suspended.',
            ], 403);
        }

        $request->setUserResolver(fn () => $user);
        Auth::setUser($user);

        return $next($request);
    }
}
