<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Throwable;

/**
 * Diagnostic de la double authentification d'un compte : heure du serveur, état de la clé
 * TOTP et code attendu à cet instant. On compare ce code avec celui de l'application
 * d'authentification : s'ils diffèrent, la clé scannée n'est pas la bonne ; s'ils sont
 * décalés d'une période, l'horloge du serveur (ou de Docker) dérive.
 */
#[Signature('app:check-2fa {email : Adresse e-mail du compte}')]
#[Description('Affiche l\'heure du serveur et le code TOTP attendu pour un compte (diagnostic local)')]
class CheckTwoFactor extends Command
{
    public function handle(Google2FA $engine, AuditLogger $audit): int
    {
        // Diagnostic de poste de développement uniquement : jamais de code attendu affiché en production.
        if (app()->isProduction()) {
            $this->components->error('Commande de diagnostic réservée au poste de développement.');

            return self::FAILURE;
        }

        $now = now();
        $this->components->twoColumnDetail('Heure du serveur (UTC)', $now->utc()->format('Y-m-d H:i:s'));
        $this->components->twoColumnDetail('Fuseau de l\'application', (string) config('app.timezone'));

        $user = User::where('email', (string) $this->argument('email'))->first();

        if ($user === null) {
            $this->components->error('Compte introuvable.');

            return self::FAILURE;
        }

        if ($user->two_factor_secret === null) {
            $this->components->warn('Aucune clé TOTP : cliquez sur « Enable 2FA » dans Paramètres > Sécurité.');

            return self::SUCCESS;
        }

        try {
            $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
        } catch (Throwable) {
            $this->components->error('Clé illisible : APP_KEY a changé depuis l\'activation. Désactivez puis réactivez la double authentification.');

            return self::FAILURE;
        }

        $audit->record('two_factor.diagnosed', $user, ['via' => 'console']);

        $period = 30;
        $remaining = $period - ($now->getTimestamp() % $period);

        $this->components->twoColumnDetail('État', $user->two_factor_confirmed_at ? 'confirmée' : 'en attente de confirmation');
        $this->components->twoColumnDetail('Code attendu maintenant', $engine->getCurrentOtp($secret)." (encore {$remaining} s)");
        $this->newLine();
        $this->line('Comparez avec le code affiché par l\'application d\'authentification au même moment.');
        $this->line('Code différent : la clé scannée n\'est pas celle du serveur (supprimez l\'entrée et rescannez).');
        $this->line('Code de la période précédente ou suivante : l\'horloge du serveur ou de Docker dérive.');

        return self::SUCCESS;
    }
}
