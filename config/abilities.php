<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Ability registry
|--------------------------------------------------------------------------
|
| Every ability the application knows, as `<resource>.<verb>` strings, and the
| roles that grant them. This is the one place a new resource is declared;
| `make:feature` appends to the marker lines below. Roles are synced into the
| roles table by `kit:setup` (and `authorization:sync-roles`), so editing this
| file and re-running setup is how a role changes.
|
| Abilities carry no scope: a role is held in a team, and the team is can()'s
| scope argument (docs/kit/conventions.md, team tenancy).
|
*/

return [

    'abilities' => [
        'app.access',
        'users.view',
        'users.manage',
        'invites.view',
        'invites.manage',
        'roles.manage',
        'ai.use',
        'webhooks.manage',
        'clients.view',
        'clients.manage',
        'projects.view',
        'projects.manage',
        'projects.publish',
        // The shipped translations are the platform's, not a team's, so no
        // role grants this: only is_root holds it.
        'locales.manage',
        'consent.view',
        'consent.manage',
        // Hosted crumb: accepting the DPA on the team's behalf.
        'dpa.accept',
        // The team's white-label branding.
        'branding.manage',
        // kit:abilities
    ],

    'roles' => [
        'owner' => [
            'name' => 'Owner',
            'level' => 300,
            'abilities' => [
                'app.access',
                'users.view',
                'users.manage',
                'invites.view',
                'invites.manage',
                'roles.manage',
                'ai.use',
                'webhooks.manage',
                'clients.view',
                'clients.manage',
                'projects.view',
                'projects.manage',
                'projects.publish',
                'consent.view',
                'consent.manage',
                'dpa.accept',
                'branding.manage',
                // kit:role:owner
            ],
        ],
        'admin' => [
            'name' => 'Admin',
            'level' => 200,
            'abilities' => [
                'app.access',
                'users.view',
                'users.manage',
                'invites.view',
                'invites.manage',
                'ai.use',
                'webhooks.manage',
                'clients.view',
                'clients.manage',
                'projects.view',
                'projects.manage',
                'projects.publish',
                'consent.view',
                'consent.manage',
                'branding.manage',
                // kit:role:admin
            ],
        ],
        'member' => [
            'name' => 'Member',
            'level' => 100,
            'abilities' => [
                'app.access',
                'clients.view',
                'projects.view',
                'projects.manage',
                'projects.publish',
                'consent.view',
                // kit:role:member
            ],
        ],
        // A client's person. The membership names the client; its projects
        // are all they see, and the client's rights narrow what these
        // abilities allow there (ProjectPolicy). Invited from the client
        // page, never from the people page.
        'client' => [
            'name' => 'Client',
            'level' => 50,
            'abilities' => [
                'app.access',
                'projects.view',
                'projects.manage',
                'projects.publish',
                'consent.view',
            ],
        ],
    ],

    'cache_ttl_seconds' => 3600,

];
