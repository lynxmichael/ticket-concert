<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un compte suspendu par le superadmin doit perdre l'accès immédiatement, y compris
 * s'il détient déjà un jeton Sanctum valide. On révoque le jeton au passage pour que
 * la suspension soit effective et non simplement « refusée à chaque requête ».
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            $user->tokens()->delete();

            abort(403, 'Votre compte a été suspendu. Contactez l\'administrateur.');
        }

        return $next($request);
    }
}
