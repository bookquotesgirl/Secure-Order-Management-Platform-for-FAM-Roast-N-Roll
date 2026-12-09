<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every account except customers (staff, managers, admins, auditors) must have MFA switched on
 * before using protected pages. Customers may opt in.
 */
class EnsureMfaEnrolled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->role?->name !== 'customer' && ! $user->hasMfa() && ! $request->routeIs('mfa.*', 'logout')) {
            return redirect()->route('mfa.setup')
                ->with('status', 'Staff accounts must turn on two-factor authentication before continuing.');
        }

        return $next($request);
    }
}
