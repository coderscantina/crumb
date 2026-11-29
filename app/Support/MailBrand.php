<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\BrandData;

/**
 * The brand of the notification being sent right now, set by
 * App\Listeners\BrandNotification and read by the mail layout and the
 * subjects. Scoped, so a request or a queued job starts from the install
 * brand.
 */
final class MailBrand
{
    private ?BrandData $brand = null;

    public function use(BrandData $brand): void
    {
        $this->brand = $brand;
    }

    public function current(): BrandData
    {
        return $this->brand ??= Brand::install();
    }

    public static function name(): string
    {
        return app(self::class)->current()->name;
    }
}
