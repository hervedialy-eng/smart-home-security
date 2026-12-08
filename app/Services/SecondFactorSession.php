<?php

namespace App\Services;

use Illuminate\Contracts\Session\Session;

/**
 * Preuve, dans la session courante, qu'un second facteur a été présenté
 * (code TOTP, code de secours ou passkey). Un mot de passe seul ne suffit pas.
 */
class SecondFactorSession
{
    public const KEY = 'auth.second_factor_verified_at';

    public function __construct(private readonly Session $session) {}

    public function markVerified(): void
    {
        $this->session->put(self::KEY, now()->getTimestamp());
    }

    public function isVerified(): bool
    {
        return $this->session->has(self::KEY);
    }
}
