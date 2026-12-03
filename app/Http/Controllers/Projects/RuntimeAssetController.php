<?php

declare(strict_types=1);

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Support\RuntimeBuild;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /api/runtime/{file}: the runtime build's loader and UI chunk for the
 * banner preview, so the admin shows the banner with the very code that is
 * published. The loader loads the chunk from its own directory, which is
 * why both come from here.
 */
final class RuntimeAssetController extends Controller
{
    public function __invoke(string $file, RuntimeBuild $runtime): Response
    {
        $this->authorize('viewAny', Project::class);

        // The preview draws the button itself, so it asks for the chunk without knowing its hash.
        if ($file === 'button.js') {
            $file = $runtime->buttonFile();
        }

        abort_unless($runtime->serves($file), 404);

        return response($runtime->read($file), 200, [
            'Content-Type' => 'text/javascript; charset=utf-8',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
