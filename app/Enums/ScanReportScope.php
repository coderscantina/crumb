<?php

declare(strict_types=1);

namespace App\Enums;

/** Which weekly scan report a person gets for a project: none, this project's, or every project of its client. */
enum ScanReportScope: string
{
    case None = 'none';
    case Project = 'project';
    case Client = 'client';
}
