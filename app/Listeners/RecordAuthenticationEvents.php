<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * Journalise les événements d'authentification sensibles.
 * Aucune donnée de mot de passe, code ou jeton n'est enregistrée.
 */
class RecordAuthenticationEvents
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function onLogin(Login $event): void
    {
        $this->record('auth.login', $event->user);
    }

    public function onLogout(Logout $event): void
    {
        $this->record('auth.logout', $event->user);
    }

    public function onFailed(Failed $event): void
    {
        // On ne journalise pas l'identifiant saisi s'il ne correspond à aucun compte.
        $this->record('auth.failed', $event->user);
    }

    public function onLockout(Lockout $event): void
    {
        $this->audit->record('auth.lockout');
    }

    public function onPasswordReset(PasswordReset $event): void
    {
        $this->record('auth.password_reset', $event->user);
    }

    public function onTwoFactorConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        $this->record('auth.2fa_enabled', $event->user);
    }

    public function onTwoFactorDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        $this->record('auth.2fa_disabled', $event->user);
    }

    public function onTwoFactorFailed(TwoFactorAuthenticationFailed $event): void
    {
        $this->record('auth.2fa_failed', $event->user);
    }

    public function onRecoveryCodesGenerated(RecoveryCodesGenerated $event): void
    {
        $this->record('auth.recovery_codes_regenerated', $event->user);
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'onLogin',
            Logout::class => 'onLogout',
            Failed::class => 'onFailed',
            Lockout::class => 'onLockout',
            PasswordReset::class => 'onPasswordReset',
            TwoFactorAuthenticationConfirmed::class => 'onTwoFactorConfirmed',
            TwoFactorAuthenticationDisabled::class => 'onTwoFactorDisabled',
            TwoFactorAuthenticationFailed::class => 'onTwoFactorFailed',
            RecoveryCodesGenerated::class => 'onRecoveryCodesGenerated',
        ];
    }

    private function record(string $action, mixed $user): void
    {
        $user = $user instanceof User ? $user : null;

        $this->audit->record($action, $user, actor: $user);
    }
}
