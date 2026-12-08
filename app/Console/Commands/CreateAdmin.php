<?php

namespace App\Console\Commands;

use App\Enums\SiteRole;
use App\Models\Site;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Crée le premier administrateur et son site. L'inscription publique est fermée.
 * Le mot de passe est saisi de façon masquée et n'apparaît jamais dans l'historique.
 */
#[Signature('app:create-admin {email : Adresse e-mail de l\'administrateur} {--name= : Nom affiché} {--site= : Nom du site à créer}')]
#[Description('Crée un administrateur (et optionnellement un site) en dehors de l\'inscription publique')]
class CreateAdmin extends Command
{
    public function handle(AuditLogger $audit): int
    {
        $email = (string) $this->argument('email');
        $name = $this->option('name') ?: text('Nom affiché', required: true);
        $siteName = $this->option('site') ?: text('Nom du site', default: 'Domicile');
        $secret = password('Mot de passe (12 caractères minimum)', required: true);

        $validator = Validator::make(
            ['email' => $email, 'password' => $secret],
            [
                'email' => ['required', 'email', 'unique:users,email'],
                'password' => ['required', Password::min(12)->mixedCase()->numbers()->symbols()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($email, $name, $siteName, $secret, $audit) {
            $user = User::create(['name' => $name, 'email' => $email, 'password' => $secret]);
            $user->forceFill(['email_verified_at' => now()])->save();

            $site = Site::create(['name' => $siteName]);
            $site->addMember($user, SiteRole::Admin);

            $audit->record('admin.created', $user, ['via' => 'console'], $site, $user);
        });

        $this->components->info("Administrateur {$email} créé. À la première connexion, activez la double authentification.");

        return self::SUCCESS;
    }
}
