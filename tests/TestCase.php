<?php

namespace Tests;

use App\Models\User;
use App\Services\SecondFactorSession;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    /**
     * Connecte l'utilisateur avec une session dont le second facteur a été vérifié.
     */
    protected function actingAsVerified(User $user): static
    {
        return $this->actingAs($user)->withSession([SecondFactorSession::KEY => now()->getTimestamp()]);
    }
}
