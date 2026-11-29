<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Invite;
use App\Models\Passkey;
use App\Models\User;
use App\Support\CurrentTeam;
use App\Support\TeamPartition;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Kit\Reactive\Contracts\Partition;
use Laravel\Passkeys\Passkeys;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Per request and per job: Octane and the queue worker drop scoped
        // instances between them, so a team never leaks into the next one.
        $this->app->scoped(CurrentTeam::class);
        $this->app->bind(Partition::class, TeamPartition::class);

        // crumb runs the passkey ceremonies on its own routes (routes/auth.php)
        // so they share the sign-in path, the step-up and the rate limits.
        Passkeys::ignoreRoutes();
        Passkeys::usePasskeyModel(Passkey::class);
    }

    public function boot(): void
    {
        $this->configureModels();
        $this->configureRateLimiting();
        $this->configureAccessTokens();
        $this->configureTeamScope();
    }

    /**
     * The team scope outside the global scope itself: a job runs in the team
     * that dispatched it, `{user}` only ever binds a member of the current
     * team, and the token-gated invite pages bind across teams, because the
     * invitee is not in the invite's team yet.
     */
    private function configureTeamScope(): void
    {
        Queue::createPayloadUsing(fn (): array => ['team_id' => $this->app->make(CurrentTeam::class)->id()]);

        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            $team = $event->job->payload()['team_id'] ?? null;
            $this->app->make(CurrentTeam::class)->enterJob(spl_object_id($event->job), is_string($team) ? $team : null);
        });

        // A failing job raises two of these; leaveJob() acts on the first.
        foreach ([JobProcessed::class, JobFailed::class, JobExceptionOccurred::class] as $done) {
            Event::listen($done, fn (JobProcessed|JobFailed|JobExceptionOccurred $event) => $this->app->make(CurrentTeam::class)->leaveJob(spl_object_id($event->job)));
        }

        Route::bind('user', fn (string $value): User => User::query()
            ->whereHas('memberships', fn ($query) => $query->where('team_id', $this->app->make(CurrentTeam::class)->id() ?? ''))
            ->findOrFail($value));

        Route::bind('publicInvite', fn (string $value): Invite => Invite::query()->withoutTeamScope()->findOrFail($value));
    }

    /**
     * Strict in every environment, production included. Running strict only
     * in development means a non-fillable mass assignment throws on a laptop
     * and is silently dropped on the server; that trap is worth the small
     * cost of the checks.
     */
    private function configureModels(): void
    {
        Model::preventSilentlyDiscardingAttributes();
        Model::preventAccessingMissingAttributes();
        Model::preventLazyLoading(! $this->app->isProduction());
    }

    /**
     * `auth:sanctum` accepts a bearer token on every route it guards, the SPA's
     * own API included. A personal access token is meant for the MCP endpoint
     * only, so everywhere else it does not authenticate: a leaked token cannot
     * export the account's data or read its sessions.
     */
    private function configureAccessTokens(): void
    {
        Sanctum::authenticateAccessTokensUsing(
            fn (PersonalAccessToken $token, bool $isValid): bool => $isValid && request()->routeIs('mcp'),
        );
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('sensitive', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
        RateLimiter::for('app', fn (Request $request) => Limit::perMinute(300)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
        RateLimiter::for('public', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('ai', fn (Request $request) => Limit::perMinute((int) config('ai.limits.rate_limit', 20))->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
    }
}
