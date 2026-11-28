<?php

declare(strict_types=1);

namespace App\Enums;

enum PublicationStatus: string
{
    /** Compiled and waiting for the client's approval. */
    case Pending = 'pending';

    /** Written to the publish disk; its config version is live or was. */
    case Published = 'published';

    /** The client declined it. */
    case Rejected = 'rejected';

    /** A later publish replaced it before anyone approved it. */
    case Superseded = 'superseded';
}
