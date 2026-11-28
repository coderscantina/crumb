<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a client's people may do with the client's projects (decision 0003).
 * Every setting lets them see the projects; the agency always edits them.
 */
enum ClientRights: string
{
    /** They look, nothing else. */
    case ReadOnly = 'read-only';

    /** Every publish waits until one of them approves it. */
    case Approve = 'approve';

    /** They edit and publish their projects themselves. */
    case Edit = 'edit';
}
