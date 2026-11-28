<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ClientRights;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Role;
use App\Models\Team;
use App\Models\User;
use App\Support\CurrentTeam;
use Illuminate\Database\Seeder;

/**
 * One verified account per role, for local development only:
 * `<role>@crumb.test` with the password `password`, no two-factor. Re-running
 * puts the role, verification and 2FA back but keeps a changed password.
 * `GET /dev/login/{role}` signs in as these. `client@crumb.test` is one of
 * the people of the client "Demo client", which approves before publish.
 */
class DevSeeder extends Seeder
{
    public const string PASSWORD = 'password';

    public static function email(string $role): string
    {
        return "{$role}@crumb.test";
    }

    public const string TEAM = 'Dev team';

    public const string CLIENT = 'Demo client';

    public function run(): void
    {
        $team = Team::query()->firstOrCreate(['name' => self::TEAM]);
        $client = app(CurrentTeam::class)->run($team, fn (): Client => Client::query()->firstOrCreate(
            ['name' => self::CLIENT],
            ['rights' => ClientRights::Approve],
        ));

        foreach (Role::query()->get() as $role) {
            $user = User::query()->firstOrNew(['email' => self::email($role->key)]);

            if (! $user->exists) {
                $user->password = self::PASSWORD;
            }

            $user->name = $role->name;
            $user->current_team_id = $team->id;
            $user->is_root = false;
            $user->email_verified_at ??= now();
            $user->two_factor_secret = null;
            $user->two_factor_backup_codes = null;
            $user->two_factor_confirmed_at = null;
            $user->save();

            Membership::query()->withoutTeamScope()->updateOrCreate(
                ['team_id' => $team->id, 'user_id' => $user->id],
                ['role_id' => $role->id, 'client_id' => $role->key === Role::CLIENT ? $client->id : null],
            );
        }
    }
}
