<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Client;
use App\Models\Team;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use App\Support\Brand;
use App\Support\CurrentTeam;
use App\Support\Hosted;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The authenticated user plus everything the SPA needs to decide what to
 * show: the team the app acts in, the abilities there, the other teams the
 * person can switch to, and the brand the shell wears in that team.
 */
#[TypeScript]
class MeData extends Data
{
    /**
     * @param  array<int, string>  $abilities
     * @param  array<int, TeamData>  $teams
     */
    public function __construct(
        public UserData $user,
        public array $abilities,
        public ?TeamData $team,
        public array $teams,
        public BrandData $brand,
        public ?ClientRefData $client = null,
        // Hosted crumb: the team must accept the current DPA before the app opens.
        public bool $dpaRequired = false,
        // A zip install with new code and old migrations (decision 0014).
        public ?UpgradeData $upgrade = null,
    ) {}

    public static function fromUser(User $user): self
    {
        $current = app(CurrentTeam::class)->id();
        $teams = Team::query()
            ->whereIn('id', $user->memberships()->select('team_id'))
            ->orderBy('name')
            ->get();

        return new self(
            user: UserData::fromModel($user),
            abilities: app(AuthorizationService::class)->abilitiesFor($user),
            team: ($team = $teams->firstWhere('id', $current)) instanceof Team ? TeamData::fromModel($team) : null,
            teams: $teams->map(TeamData::fromModel(...))->values()->all(),
            brand: Brand::forTeam($current),
            // A client's person: which client, with which rights (decision 0003).
            client: ($client = Client::query()->find($user->clientIdIn($current))) instanceof Client ? ClientRefData::fromModel($client) : null,
            dpaRequired: Hosted::dpaRequired($current),
            upgrade: UpgradeData::pendingFor($user),
        );
    }
}
