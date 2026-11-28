<?php

declare(strict_types=1);

namespace App\Actions\Install;

use RuntimeException;

/** The installer will not run over an existing install. The message is for the person. */
final class InstallRefused extends RuntimeException {}
