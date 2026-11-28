<?php

declare(strict_types=1);

namespace Tests\Fixtures\Records;

use App\Models\User;
use App\Services\Auth\AuthorizationService;

/** Checked against the gadget's own team, as a generated policy is. */
final class GadgetPolicy
{
    public function viewAny(User $user): bool
    {
        return app(AuthorizationService::class)->can($user, 'app.access');
    }

    public function view(User $user, Gadget $gadget): bool
    {
        return app(AuthorizationService::class)->can($user, 'app.access', $gadget->team_id);
    }

    public function update(User $user, Gadget $gadget): bool
    {
        return app(AuthorizationService::class)->can($user, 'app.access', $gadget->team_id);
    }
}
