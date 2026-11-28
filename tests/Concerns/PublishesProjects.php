<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\ClientRights;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Project;
use App\Models\Role;
use App\Models\Team;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use App\Support\CurrentTeam;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

/**
 * Publishing against a fake disk and a stand-in runtime build
 * (tests/Fixtures/runtime), validation of what was written against
 * docs/contracts/schema.v1.json, and client people for the rights tests.
 */
trait PublishesProjects
{
    protected const string PUBLISH_URL = 'https://cdn.crumb.test/crumb';

    protected function fakePublishing(): Filesystem
    {
        config([
            'crumb.runtime_path' => base_path('tests/Fixtures/runtime'),
            'crumb.publish.disk' => 'crumb',
            'crumb.publish.url' => self::PUBLISH_URL,
            'crumb.endpoint' => 'https://crumb.test/api/consent',
        ]);

        return Storage::fake('crumb');
    }

    /** One of a client's people, signed in to the client's team. */
    protected function clientPerson(Client $client): User
    {
        if (! Role::query()->where('key', Role::CLIENT)->exists()) {
            $this->seedRoles();
        }

        $user = User::factory()->create();
        Membership::query()->withoutTeamScope()->create([
            'team_id' => $client->team_id,
            'user_id' => $user->id,
            'role_id' => Role::byKey(Role::CLIENT)->id,
            'client_id' => $client->id,
        ]);
        $user->current_team_id = $client->team_id;
        $user->save();
        app(AuthorizationService::class)->invalidateUser($user);
        app(CurrentTeam::class)->forget();

        return $user;
    }

    protected function projectFor(ClientRights $rights, ?Team $team = null): Project
    {
        $client = Client::factory()->rights($rights)->create(['team_id' => ($team ?? $this->team())->id]);

        // Set by hand: outside a signed-in request no team is current, and
        // the team scope then finds no client at all.
        return Project::factory()->create(['team_id' => $client->team_id, 'client_id' => $client->id])->setRelation('client', $client);
    }

    /**
     * What breaks `$defs/<$definition>` in a JSON document, empty when valid.
     *
     * @return array<int, string>
     */
    protected function schemaErrors(string $definition, string $json): array
    {
        $validator = new Validator;
        $validator->setMaxErrors(20);
        $validator->resolver()?->registerFile('urn:crumb-consent:schema:1', base_path('docs/contracts/schema.v1.json'));

        $result = $validator->validate(json_decode($json, false, 512, JSON_THROW_ON_ERROR), "urn:crumb-consent:schema:1#/\$defs/{$definition}");

        if ($result->isValid()) {
            return [];
        }

        $errors = [];
        foreach ((new ErrorFormatter)->format($result->error(), true) as $path => $messages) {
            foreach ((array) $messages as $message) {
                $errors[] = "{$path}: {$message}";
            }
        }

        return $errors;
    }

    /** The config inside a published project file. */
    protected function configIn(string $projectFile): string
    {
        $this->assertMatchesRegularExpression('/^self\.crumbConfig=\{.*\};\n/s', $projectFile);

        return substr($projectFile, strlen('self.crumbConfig='), strpos($projectFile, ";\n") - strlen('self.crumbConfig='));
    }
}
