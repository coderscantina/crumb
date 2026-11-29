<?php

declare(strict_types=1);

namespace App\Actions\Brandings;

use App\Models\Branding;
use App\Models\User;
use App\Services\Attachments\AttachmentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * The current team's logo: one attachment on its branding row. A new upload
 * replaces the old file, which goes once the swap is committed.
 */
final class SetBrandingLogo
{
    public function __construct(
        private readonly AttachmentStorage $attachments,
    ) {}

    public function replace(UploadedFile $file, User $uploader): Branding
    {
        return DB::transaction(function () use ($file, $uploader): Branding {
            $branding = Branding::query()->lockForUpdate()->firstOrCreate();
            $previous = $branding->logo;

            $branding->logo_attachment_id = $this->attachments->store($branding, $file, $uploader)->id;
            $branding->save();

            if ($previous !== null) {
                $this->attachments->delete($previous);
            }

            return $branding;
        });
    }

    public function remove(): ?Branding
    {
        return DB::transaction(function (): ?Branding {
            $branding = Branding::query()->lockForUpdate()->first();
            $logo = $branding?->logo;

            if ($branding !== null && $logo !== null) {
                $branding->logo_attachment_id = null;
                $branding->save();
                $this->attachments->delete($logo);
            }

            return $branding;
        });
    }
}
