<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Models\Pelanggan;
use Laravel\Sanctum\PersonalAccessToken;
use Illuminate\Support\Facades\Log;

class CustomerAuth
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (!$token) {
            return response()->json([
                'success' => false,
                'message' => 'Token tidak ditemukan'
            ], 401);
        }

        // Find the token in database
        $accessToken = PersonalAccessToken::findToken($token);

        if (!$accessToken) {
            return response()->json([
                'success' => false,
                'message' => 'Token tidak valid'
            ], 401);
        }

        $expirationMinutes = config('sanctum.expiration');
        $isExpired = ($accessToken->expires_at && $accessToken->expires_at->isPast())
            || ($expirationMinutes && $accessToken->created_at && $accessToken->created_at->lte(now()->subMinutes((int) $expirationMinutes)));

        if ($isExpired) {
            $accessToken->delete();
            return response()->json([
                'success' => false,
                'message' => 'Token sudah kedaluwarsa'
            ], 401);
        }

        // Get the customer from token
        $customer = $accessToken->tokenable;

        if (!$customer || !($customer instanceof Pelanggan)) {
            return response()->json([
                'success' => false,
                'message' => 'Token tidak valid untuk customer'
            ], 401);
        }

        // Allow 'aktif' and 'bayar double' (consistent with CustomerAuthController::login)
        if (!in_array($customer->status, ['aktif', 'bayar double'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Akun customer tidak aktif'
            ], 401);
        }

        // Set the authenticated customer
        $request->setUserResolver(function () use ($customer) {
            return $customer;
        });

        return $next($request);
    }
}
