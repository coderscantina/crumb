<?php

declare(strict_types=1);

namespace App\Actions\Install;

use App\Actions\Roles\SyncRoles;
use App\Actions\Users\CreateUser;
use App\Models\User;
use App\Rules\BoundedString;
use App\Support\EnvFile;
use App\Support\InstallState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

/**
 * The web installer's last step (installer/, decision 0014), run once the
 * app boots on the settings the person typed: migrate, sync the roles,
 * create the first account, write `.env`, record the install state.
 *
 * The account is the install's operator, so it is root and its address
 * counts as confirmed: a typo in the mail settings must not lock the only
 * owner out. The account and `.env` are written in one transaction, and the
 * install state, which locks the installer for good, comes last, so a
 * failure anywhere before it leaves an install the person can retry.
 */
final class CompleteInstall
{
    public function __construct(
        private readonly InstallState $state,
        private readonly SyncRoles $syncRoles,
        private readonly CreateUser $createUser,
    ) {}

    /**
     * The first account's fields, checked like a registration's. The email
     * needs no unique rule: the database holds no account yet.
     *
     * @return array<string, mixed>
     */
    public static function ownerRules(): array
    {
        return [
            'name' => [new BoundedString(1, 128)],
            'email' => ['required', 'email:rfc', 'max:255'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    /**
     * @param  array{name: string, email: string, password: string}  $owner
     * @param  array<string, string>  $env
     */
    public function execute(array $owner, array $env): User
    {
        if ($this->state->exists() || file_exists(app()->environmentFilePath())) {
            throw new InstallRefused('crumb is installed here already.');
        }

        if (Schema::hasTable('users') && User::query()->exists()) {
            throw new InstallRefused('This database holds a crumb install already. Use an empty database.');
        }

        if (Artisan::call('migrate', ['--force' => true]) !== 0) {
            throw new RuntimeException('The migrations failed: '.trim(Artisan::output()));
        }

        $this->syncRoles->execute();

        $user = DB::transaction(function () use ($owner, $env): User {
            $user = $this->createUser->execute([...$owner, 'email_verified_at' => now()]);
            $user->is_root = true;
            $user->save();

            EnvFile::create(app()->environmentFilePath(), $env);

            return $user;
        });

        $this->state->write((string) config('app.version'));

        return $user;
    }
}
