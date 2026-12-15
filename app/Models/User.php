<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\ResetPassword;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;

// is_admin and kind are deliberately not fillable: they can't be set through any form.
#[Fillable(['name', 'email', 'password', 'group_number'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable;

    /** A fallback admin with a password. */
    public const KIND_LOCAL = 'local';

    /** A password account managed on the website; never an admin. */
    public const KIND_USER = 'user';

    /** A shared account that members log into through Keycloak. */
    public const KIND_TEAM = 'team';

    /** The kinds that log in with a password (login form, password reset, profile). */
    public const PASSWORD_KINDS = [self::KIND_LOCAL, self::KIND_USER];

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
            'is_admin' => 'boolean',
        ];
    }

    public function isLocal(): bool
    {
        return $this->kind === self::KIND_LOCAL;
    }

    public function isTeam(): bool
    {
        return $this->kind === self::KIND_TEAM;
    }

    /** Only the fallback admin can log in with a passkey (see the passkeys design). */
    public function canUsePasskeys(): bool
    {
        return $this->isLocal();
    }

    /**
     * A fallback admin with a passkey: its password no longer works (login, reset, profile).
     */
    public function hasPasskeys(): bool
    {
        return $this->canUsePasskeys() && $this->hasPasskeysEnabled();
    }

    /** Logs in with a password: a fallback admin without a passkey, or a gebruiker. */
    public function usesPassword(): bool
    {
        return in_array($this->kind, self::PASSWORD_KINDS, true) && ! $this->hasPasskeys();
    }

    /**
     * Whether this account is the one linked to the function (a team or password account).
     */
    public function isLinkedTo(Role $role): bool
    {
        return $role->user_id === $this->id && in_array($this->kind, Role::LINKABLE_KINDS, true);
    }

    /**
     * The keys of the districts this account looks after: the district whose code is the
     * team's group number, and every district whose function is linked to this account.
     *
     * @return list<string>
     */
    public function districtKeys(): array
    {
        $keys = [];

        if ($this->isTeam() && filled($this->group_number)) {
            $keys = District::query()
                ->whereRaw('upper(code) = ?', [strtoupper((string) $this->group_number)])
                ->pluck('key')
                ->all();
        }

        if (in_array($this->kind, Role::LINKABLE_KINDS, true)) {
            $keys = [...$keys, ...Role::query()
                ->where('category', Role::DISTRICT)
                ->where('user_id', $this->id)
                ->pluck('key')
                ->all()];
        }

        return array_values(array_unique($keys));
    }

    /** Admins look after every district. */
    public function managesDistrict(string $key): bool
    {
        return (bool) $this->is_admin || in_array($key, $this->districtKeys(), true);
    }

    /** @return HasMany<AccountFunction, $this> */
    public function functionLinks(): HasMany
    {
        return $this->hasMany(AccountFunction::class);
    }

    /** @return HasMany<Activity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    /**
     * Send the (Dutch) password reset e-mail.
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPassword($token));
    }

    /**
     * Make any current password unusable and log the account out everywhere: used when an
     * account switches between password and Groepsadmin login.
     */
    public function dropPassword(): void
    {
        $this->forceFill([
            'password' => Str::random(64),
            'remember_token' => Str::random(60),
        ])->save();

        $this->endSessions();
    }

    /**
     * E-mail a "choose your password" link (a gebruiker that was just created, or a team
     * switched back to a password).
     */
    public function sendPasswordInvitation(): void
    {
        $this->notify(new ResetPassword(Password::broker()->createToken($this), newAccount: true));
    }

    /**
     * Log the user out everywhere, optionally keeping one session.
     */
    public function endSessions(?string $exceptSessionId = null): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $this->getKey())
            ->when($exceptSessionId, fn ($query) => $query->where('id', '!=', $exceptSessionId))
            ->delete();
    }
}
