<?php

namespace App\Http\Middleware;

use App\Exceptions\SellerAccessDeniedException;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gates the seller dashboard (and any future seller-only routes) behind
 * "logged in AND linked to an approved seller" — the same rule the login
 * form enforces via {@see User::sellerOrFail()}, reused here
 * rather than duplicated. A user with no company yet, or one that is pending
 * or rejected, is sent to the company page (the only page open to them). A
 * suspended seller is logged out on their next request, not just blocked at
 * login time.
 */
class EnsureSellerIsAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return redirect()->route('login');
        }

        try {
            Auth::user()->sellerOrFail();
        } catch (SellerAccessDeniedException $e) {
            // Mirror of EnsureAdminIsAuthenticated: staff opening a /seller
            // URL get a 403 and stay logged in.
            if ($e->status === null && Auth::user()->isAdmin()) {
                abort(403);
            }

            if ($e->status !== 'suspended') {
                return redirect()->route('seller.company');
            }

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        return $next($request);
    }
}
