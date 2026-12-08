<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\SecondFactorSession;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Passkeys\Events\PasskeyRegistered;
use Laravel\Passkeys\Events\PasskeyVerified;

/**
 * Marque la session comme vérifiée lorsqu'un second facteur est réellement présenté.
 */
class RecordSecondFactorProof
{
    public function __construct(private readonly SecondFactorSession $proof) {}

    /** Défi TOTP (ou code de secours) réussi à la connexion. */
    public function onTwoFactorChallengePassed(ValidTwoFactorAuthenticationCodeProvided $event): void
    {
        $this->proof->markVerified();
    }

    /** Code TOTP valide saisi pour confirmer l'activation. */
    public function onTwoFactorConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        $this->proof->markVerified();
    }

    /** Assertion passkey vérifiée (connexion ou confirmation). */
    public function onPasskeyVerified(PasskeyVerified $event): void
    {
        $this->proof->markVerified();
    }

    /**
     * Enregistrement d'une PREMIÈRE passkey sur un compte sans autre facteur :
     * c'est l'activation initiale. Ajouter une passkey à un compte déjà protégé
     * ne vaut pas preuve (sinon un mot de passe volé suffirait à contourner le facteur).
     */
    public function onPasskeyRegistered(PasskeyRegistered $event): void
    {
        $user = $event->user;

        if ($user instanceof User
            && $user->two_factor_confirmed_at === null
            && $user->passkeys()->count() === 1) {
            $this->proof->markVerified();
        }
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            ValidTwoFactorAuthenticationCodeProvided::class => 'onTwoFactorChallengePassed',
            TwoFactorAuthenticationConfirmed::class => 'onTwoFactorConfirmed',
            PasskeyVerified::class => 'onPasskeyVerified',
            PasskeyRegistered::class => 'onPasskeyRegistered',
        ];
    }
}
