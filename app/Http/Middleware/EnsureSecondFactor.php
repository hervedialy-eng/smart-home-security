<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Impose un second facteur (TOTP confirmé ou passkey) avant tout accès
 * aux fonctions de surveillance. Sans second facteur, l'utilisateur est
 * redirigé vers la page Sécurité pour l'activer.
 */
class EnsureSecondFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! config('smarthome.require_second_factor') || ! $user instanceof User || $user->hasSecondFactor()) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => 'Second facteur requis : activez la double authentification ou une passkey.',
                'code' => 'second_factor_required',
            ], 403);
        }

        return redirect()->route('security.edit')
            ->with('status', 'second-factor-required');
    }
}
