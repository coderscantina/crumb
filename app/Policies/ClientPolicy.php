<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * `clients.view` for viewAny/view, `clients.manage` for create/update/delete.
 * The client role holds neither, so a client's people never see the list of
 * clients.
 */
class ClientPolicy extends ResourcePolicy
{
    protected string $resource = 'clients';
}
