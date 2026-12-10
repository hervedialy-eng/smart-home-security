<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorSetupTest extends TestCase
{
    use RefreshDatabase;

    private function currentCode(User $user): string
    {
        $secret = Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret);

        return app(Google2FA::class)->getCurrentOtp($secret);
    }

    /**
     * Régression : réafficher la page Sécurité (préchargement d'un lien du menu redirigé
     * vers elle, fermeture puis réouverture de la fenêtre…) effaçait la clé en attente.
     * Le QR code déjà scanné ne valait plus rien et tout code était refusé.
     */
    public function test_pending_secret_survives_security_page_reload_and_code_is_accepted(): void
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        $user = User::factory()->create();
        $session = ['auth.password_confirmed_at' => time()];

        $this->actingAs($user)->withSession($session)
            ->post(route('two-factor.enable'))
            ->assertSessionHasNoErrors();

        $secret = $user->fresh()->two_factor_secret;
        $this->assertNotNull($secret);

        // Page réaffichée plusieurs secondes après l'activation.
        $this->withSession([
            'two_factor_empty_at' => time() - 10,
            'two_factor_confirming_at' => time() - 10,
        ])->get(route('security.edit'))->assertOk();

        $this->assertSame($secret, $user->fresh()->two_factor_secret);

        // Cliquer de nouveau sur « Enable 2FA » garde la même clé.
        $this->post(route('two-factor.enable'))->assertSessionHasNoErrors();
        $this->assertSame($secret, $user->fresh()->two_factor_secret);

        $this->post(route('two-factor.confirm'), ['code' => $this->currentCode($user)])
            ->assertSessionDoesntHaveErrors([], null, 'confirmTwoFactorAuthentication');

        $this->assertNotNull($user->fresh()->two_factor_confirmed_at);
    }

    public function test_wrong_code_is_refused(): void
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        $user = User::factory()->create();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('two-factor.enable'));

        $wrong = str_pad((string) (((int) $this->currentCode($user) + 500000) % 1000000), 6, '0', STR_PAD_LEFT);

        $this->post(route('two-factor.confirm'), ['code' => $wrong])
            ->assertSessionHasErrorsIn('confirmTwoFactorAuthentication', 'code');

        $this->assertNull($user->fresh()->two_factor_confirmed_at);
    }

    public function test_check_command_prints_expected_code(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('two-factor.enable'));

        $this->artisan('app:check-2fa', ['email' => $user->email])
            ->expectsQuestion('Code affiché maintenant par l\'application d\'authentification', $this->currentCode($user))
            ->expectsOutputToContain('Le code correspond')
            ->assertSuccessful();

        $wrong = str_pad((string) (((int) $this->currentCode($user) + 500000) % 1000000), 6, '0', STR_PAD_LEFT);

        $this->artisan('app:check-2fa', ['email' => $user->email])
            ->expectsQuestion('Code affiché maintenant par l\'application d\'authentification', $wrong)
            ->assertFailed();

        $this->assertDatabaseHas('audit_logs', ['action' => 'two_factor.diagnosed', 'target_id' => $user->id]);
    }
}
