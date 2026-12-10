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
 * TOTP, puis vérification d'un code saisi (masqué). Indique si la clé scannée est la bonne
 * et, le cas échéant, le décalage d'horloge entre le serveur (Docker) et le téléphone.
 * Aucun code valide n'est affiché.
 */
#[Signature('app:check-2fa {email : Adresse e-mail du compte}')]
#[Description('Vérifie un code TOTP saisi : clé et décalage d\'horloge (diagnostic local)')]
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

        // Le code est saisi (masqué) puis comparé : aucun code valide n'est jamais affiché.
        $code = trim((string) $this->secret('Code affiché maintenant par l\'application d\'authentification'));

        if (preg_match('/^\d{6}$/', $code) !== 1) {
            $this->components->error('Saisissez les 6 chiffres affichés par l\'application.');

            return self::FAILURE;
        }

        $counter = $engine->getTimestamp();
        $offset = null;

        // Recherche jusqu'à ±10 minutes pour mesurer un éventuel décalage d'horloge.
        for ($delta = 0; $delta <= 20 && $offset === null; $delta++) {
            foreach (array_unique([$delta, -$delta]) as $candidate) {
                if (hash_equals($engine->oathTotp($secret, $counter + $candidate), $code)) {
                    $offset = $candidate;
                    break;
                }
            }
        }

        if ($offset === null) {
            $this->components->error('Code sans rapport avec la clé du serveur : l\'entrée de l\'application ne correspond pas. Supprimez-la, rechargez la page Sécurité et rescannez le QR code.');

            return self::FAILURE;
        }

        $seconds = $offset * 30;

        if (abs($offset) <= 1) {
            $this->components->info($offset === 0
                ? 'Le code correspond : clé et horloges concordent.'
                : "Le code correspond, avec un léger décalage d'horloge ({$seconds} s), toléré.");

            return self::SUCCESS;
        }

        $this->components->error("Bonne clé, mais l'horloge du serveur et celle du téléphone diffèrent d'environ {$seconds} s. Redémarrez Docker Desktop (ou corrigez l'heure du Mac).");

        return self::FAILURE;
    }
}
