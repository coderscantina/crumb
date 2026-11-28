<?php

declare(strict_types=1);

namespace App\Actions\Hosted;

use App\Models\Signup;

/**
 * Puts an address on the hosted waitlist. An address already there, invited
 * or signed up keeps its row unchanged, so the answer never tells a visitor
 * whether someone else's address is known.
 */
final class JoinWaitlist
{
    /**
     * @param  array{email: string, name: string, agency: string, note?: string|null}  $input
     */
    public function execute(array $input): void
    {
        Signup::query()->firstOrCreate(
            ['email' => mb_strtolower($input['email'])],
            ['name' => $input['name'], 'agency' => $input['agency'], 'note' => $input['note'] ?? null],
        );
    }
}
