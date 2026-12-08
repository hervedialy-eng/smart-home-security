<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SecondFactorSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Impose un second facteur avant tout accès aux fonctions de surveillance :
 *  1. le compte doit avoir un facteur configuré (TOTP confirmé ou passkey),
 *     sinon redirection vers la page Sécurité pour l'activer ;
 *  2. la session doit prouver que ce facteur a été présenté (défi TOTP, code de
 *     secours ou passkey). Une session ouverte par mot de passe seul, ou restaurée
 *     par cookie « se souvenir de moi », est fermée et l'utilisateur doit se reconnecter.
 */
class EnsureSecondFactor
{
    public function __construct(private readonly SecondFactorSession $proof) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! config('smarthome.require_second_factor') || ! $user instanceof User) {
            return $next($request);
        }

        $wantsJson = $request->expectsJson() || $request->is('api/*');

        if (! $user->hasSecondFactor()) {
            return $wantsJson
                ? response()->json([
                    'message' => 'Second facteur requis : activez la double authentification ou une passkey.',
                    'code' => 'second_factor_required',
                ], 403)
                : redirect()->route('security.edit')->with('status', 'second-factor-required');
        }

        if ($this->proof->isVerified()) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $wantsJson
            ? response()->json([
                'message' => 'Session non vérifiée par un second facteur : reconnectez-vous.',
                'code' => 'second_factor_not_verified',
            ], 401)
            : redirect()->route('login')->with('status', 'Reconnectez-vous avec votre second facteur.');
    }
}
