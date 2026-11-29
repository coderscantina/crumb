<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Laravel\Passkeys\Passkey as PackagePasskey;

/**
 * A WebAuthn credential of one account. Extends the package's model rather
 * than App\Models\Model because the package's actions are typed against it;
 * it adds the ULID key every other table uses.
 *
 * @property string $id
 * @property string $user_id
 */
class Passkey extends PackagePasskey
{
    use HasUlids;
}
