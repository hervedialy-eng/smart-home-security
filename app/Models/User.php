<?php

namespace App\Models;

use App\Enums\SiteRole;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use NotificationChannels\WebPush\HasPushSubscriptions;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            /* @chisel-2fa */
            'two_factor_confirmed_at' => 'datetime',
            /* @end-chisel-2fa */
        ];
    }

    /** @return BelongsToMany<Site, $this, SiteMembership, 'pivot'> */
    public function sites(): BelongsToMany
    {
        return $this->belongsToMany(Site::class)
            ->using(SiteMembership::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Rôle de l'utilisateur sur un site, ou null s'il n'en est pas membre.
     */
    public function roleOn(Site|int $site): ?SiteRole
    {
        $siteId = $site instanceof Site ? $site->id : $site;

        return SiteMembership::query()
            ->where('site_id', $siteId)
            ->where('user_id', $this->id)
            ->first()
            ?->role;
    }

    /**
     * Second facteur actif : TOTP confirmé ou au moins une passkey.
     */
    public function hasSecondFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null || $this->hasPasskeysEnabled();
    }
}
