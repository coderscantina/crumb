<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Versions of the catalogue entries a project's services were copied from. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table): void {
            // The catalogue entry's version it was copied from or last updated to,
            // and whether crumb applies newer minor and patch versions (CatalogUpdates).
            $table->string('catalog_version', 16)->nullable()->after('catalog_key');
            $table->string('catalog_updates', 8)->default('auto')->after('catalog_version');
        });

        Schema::table('publications', function (Blueprint $table): void {
            // Service key => catalogue version of its services from the catalogue,
            // so the publish review can say a service was updated to a version.
            $table->json('catalog')->nullable()->after('decline_reason');
        });
    }

    public function down(): void
    {
        Schema::table('publications', fn (Blueprint $table) => $table->dropColumn('catalog'));
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn(['catalog_version', 'catalog_updates']));
    }
};
