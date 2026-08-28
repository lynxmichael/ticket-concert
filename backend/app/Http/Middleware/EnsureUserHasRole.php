<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage : ->middleware('role:superadmin') ou 'role:artist,superadmin'.
 * Le superadmin est implicitement autorisé partout où 'superadmin' est listé.
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(401, 'Authentification requise.');
        }

        if (! $user->hasRole(...$roles)) {
            abort(403, "Votre compte n'a pas accès à cette section.");
        }

        return $next($request);
    }
}
