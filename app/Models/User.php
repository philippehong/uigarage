<?php

/**
 * User
 *
 * A person with an account: a member, an editor or an admin.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Attributes        - fillable, hidden and casts (role is a UserRole enum)
 * 2. canAccessPanel()  - who may open the Filament admin
 * 3. isPro()           - the one Pro check: staff, or a Pro subscription (spec 009)
 * 4. collections()     - saved collections (spec 009, US3)
 * ---------------------------------------------------------
 *
 * @see App\Enums\UserRole - roles and what they allow
 * @see Laravel\Cashier\Billable - Stripe customer and subscriptions
 * @see Laravel\Passport\HasApiTokens - OAuth tokens for MCP clients (spec 009, US4)
 */

namespace App\Models;

use App\Enums\UserRole;
use App\Support\Billing\ProPlans;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Cashier\Billable;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property UserRole $role
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property string|null $stripe_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, MustVerifyEmail, OAuthenticatable, PasskeyUser
{
    // ──────────────────────────────────────────────
    // 1. Attributes
    // ──────────────────────────────────────────────
    // `role` is deliberately not fillable: a sign-up form must never be able
    // to make someone an editor or admin.

    /** @use HasFactory<UserFactory> */
    use Billable, HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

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
            'role' => UserRole::class,
            /* @chisel-2fa */
            'two_factor_confirmed_at' => 'datetime',
            /* @end-chisel-2fa */
        ];
    }

    // ──────────────────────────────────────────────
    // 2. canAccessPanel()
    // ──────────────────────────────────────────────
    // Filament calls this on every admin request. Only editors and admins get
    // in, and only with a verified email, so a fresh unverified account that
    // was promoted by mistake still cannot approve pages.
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->role->canUseAdmin() && $this->hasVerifiedEmail();
    }

    // ──────────────────────────────────────────────
    // 3. isPro()
    // ──────────────────────────────────────────────
    // The one Pro check (spec 009, FR-001). Staff stay Pro for good, so
    // review and testing never need a card. `subscribed()` covers active
    // plans, cancelled plans until they end, and (with
    // keepPastDueSubscriptionsActive in AppServiceProvider) plans whose
    // renewal failed while Stripe retries the card.
    public function isPro(): bool
    {
        return $this->role->canUseAdmin() || $this->subscribed(ProPlans::subscription());
    }

    // ──────────────────────────────────────────────
    // 4. collections()
    // ──────────────────────────────────────────────
    /** @return HasMany<Collection, $this> */
    public function collections(): HasMany
    {
        return $this->hasMany(Collection::class);
    }
}
