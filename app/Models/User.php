<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use App\Support\CurrentTeam;
use CodersCantina\Filter\Filterable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Kit\Reactive\Invalidation\HasReactiveInvalidation;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\TransientToken;

/**
 * @property string $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property string $locale
 * @property string|null $phone
 * @property Carbon|null $phone_verified_at
 * @property string|null $avatar_path
 * @property string|null $current_team_id
 * @property bool $is_root
 * @property string|null $two_factor_secret
 * @property array<int, string>|null $two_factor_backup_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $last_login_at
 * @property string|null $remember_token
 */
#[Fillable(['name', 'email', 'password', 'locale'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_backup_codes'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    use Auditable;
    use Filterable;

    /**
     * A session request carries a TransientToken, a bearer request the
     * PersonalAccessToken it presented, a queue job neither.
     *
     * @use HasApiTokens<PersonalAccessToken|TransientToken>
     */
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasReactiveInvalidation;
    use HasUlids;
    use Notifiable;

    /** passkeys(), the WebAuthn user handle and the names an authenticator shows. */
    use PasskeyAuthenticatable;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'locale' => 'en',
        'is_root' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_root' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_backup_codes' => 'encrypted:array',
        ];
    }

    /**
     * Stamped on every sign-in; in the history it would bury the changes an
     * admin made.
     *
     * @return array<int, string>
     */
    public function auditExclude(): array
    {
        return ['last_login_at'];
    }

    /**
     * The role in the current team, or none outside one. Read through the
     * membership, so a person in two teams has the role of the team the
     * request acts in.
     *
     * @return HasOneThrough<Role, Membership, $this>
     */
    public function role(): HasOneThrough
    {
        return $this->hasOneThrough(Role::class, Membership::class, 'user_id', 'id', 'id', 'role_id')
            ->where('memberships.team_id', app(CurrentTeam::class)->id() ?? '');
    }

    /**
     * Every team this person belongs to, across the team scope: this is what
     * the team switcher lists and what a current team is checked against.
     *
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class)->withoutTeamScope();
    }

    /**
     * The team the app opens in: `current_team_id` while a membership in it
     * exists, otherwise the oldest membership, otherwise none.
     */
    public function currentTeamId(): ?string
    {
        $teams = $this->memberships()->orderBy('id')->pluck('team_id');

        if ($this->current_team_id !== null && $teams->contains($this->current_team_id)) {
            return $this->current_team_id;
        }

        $first = $teams->first();

        return is_string($first) ? $first : null;
    }

    /**
     * The members of a team as a `users` table: every user column plus their
     * `role_id` there, so filters and sorts written against `users` read it
     * unchanged and no column is ambiguous. For listing only; a row read
     * through it carries `role_id` and is not saved back.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeMembersOf(Builder $query, ?string $team): Builder
    {
        return $query->fromSub(self::membersTable($team), 'users');
    }

    /** The query behind membersOf(), for the people list's raw union. */
    public static function membersTable(?string $team): QueryBuilder
    {
        return DB::table('users')
            ->join('memberships', 'memberships.user_id', '=', 'users.id')
            ->where('memberships.team_id', $team ?? '')
            ->select(['users.*', 'memberships.role_id']);
    }

    /**
     * The client this person belongs to in a team, or null for the agency's
     * own people. A client's person sees that client's projects only.
     */
    public function clientIdIn(Team|string|null $team): ?string
    {
        $id = $team instanceof Team ? $team->id : $team;

        if ($id === null) {
            return null;
        }

        $client = $this->memberships()->where('team_id', $id)->value('client_id');

        return is_string($client) ? $client : null;
    }

    public function isMemberOf(Team|string $team): bool
    {
        return $this->memberships()->where('team_id', $team instanceof Team ? $team->id : $team)->exists();
    }

    /**
     * The address change waiting for the link mailed to it to be opened.
     *
     * @return HasOne<EmailChange, $this>
     */
    public function emailChange(): HasOne
    {
        return $this->hasOne(EmailChange::class);
    }

    /**
     * @return HasMany<UserSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(UserSession::class);
    }

    /**
     * The named list states this user has saved.
     *
     * @return HasMany<SavedView, $this>
     */
    public function savedViews(): HasMany
    {
        return $this->hasMany(SavedView::class);
    }

    /**
     * The inbox. Overridden so rows are the app's Notification model, which
     * carries reactive invalidation and the escalation columns; the
     * framework's own model has neither, and a delivery through it would
     * write a row no subscription ever hears about.
     *
     * @return MorphMany<Notification, $this>
     */
    public function notifications(): MorphMany
    {
        return $this->morphMany(Notification::class, 'notifiable')->latest();
    }

    /**
     * What this account chose to receive, and where. A type with no row here
     * has not been chosen for and takes the type's own defaults.
     *
     * @return HasMany<NotificationPreference, $this>
     */
    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(NotificationPreference::class);
    }

    /**
     * The number waiting on the code texted to it, if one was requested.
     *
     * @return HasOne<PhoneVerification, $this>
     */
    public function phoneVerification(): HasOne
    {
        return $this->hasOne(PhoneVerification::class);
    }

    /**
     * @return HasMany<SecurityEvent, $this>
     */
    public function securityEvents(): HasMany
    {
        return $this->hasMany(SecurityEvent::class);
    }

    public function hasVerifiedPhone(): bool
    {
        return $this->phone !== null && $this->phone_verified_at !== null;
    }

    /**
     * Where the SMS channel sends. An unverified number is not a route: the
     * whole reason for verifying is that nobody can point this app's texts at
     * a stranger's handset.
     */
    public function routeNotificationForSms(): ?string
    {
        return $this->hasVerifiedPhone() ? $this->phone : null;
    }

    public function hasEnabledTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    public function hasRole(string $key): bool
    {
        return $this->role?->key === $key;
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }
}
