<?php

declare(strict_types=1);

namespace App\Http\Controllers\Brandings;

use App\Actions\Brandings\SetBrandingLogo;
use App\Data\BrandingData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Brandings\LogoBrandingRequest;
use App\Models\Attachment;
use App\Models\Branding;
use App\Models\User;
use App\Services\Attachments\AttachmentStorage;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The team logo, stored and served by AttachmentStorage. Reading it takes a
 * signed URL rather than a session, because mail clients load it too.
 */
final class LogoBrandingController extends Controller
{
    /** Replacing the team's one logo answers 200 with the branding, as the avatar does. */
    public function store(LogoBrandingRequest $request, SetBrandingLogo $logo): JsonResponse
    {
        $this->authorize('create', Branding::class);

        /** @var User $user */
        $user = $request->user();

        return response()->json(BrandingData::of($logo->replace($request->file('logo'), $user)));
    }

    public function destroy(SetBrandingLogo $logo): BrandingData
    {
        $this->authorize('create', Branding::class);

        return BrandingData::of($logo->remove());
    }

    /** Only an attachment that is some team's current logo is served here. */
    public function show(string $logo, AttachmentStorage $attachments): StreamedResponse
    {
        $attachment = Attachment::query()->withoutTeamScope()
            ->whereKey($logo)
            ->whereIn('id', Branding::query()->withoutTeamScope()->select('logo_attachment_id'))
            ->firstOrFail();

        return $attachments->response($attachment);
    }
}
