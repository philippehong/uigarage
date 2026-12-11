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
 * 3. isPro()           - the one Pro check (staff until billing ships)
 * ---------------------------------------------------------
 *
 * @see App\Enums\UserRole - roles and what they allow
 */

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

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
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, MustVerifyEmail, PasskeyUser
{
    // ──────────────────────────────────────────────
    // 1. Attributes
    // ──────────────────────────────────────────────
    // `role` is deliberately not fillable: a sign-up form must never be able
    // to make someone an editor or admin.

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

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
    // The one Pro check (spec 006, FR-026). Billing is not built yet, so
    // only staff count as Pro for now. The billing spec adds "has an
    // active subscription" here and nowhere else.
    public function isPro(): bool
    {
        return $this->role->canUseAdmin();
    }
}
