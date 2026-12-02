<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Services a visitor accepted one by one, and asking every visitor again by hand (decision 0028). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consent_records', function (Blueprint $table): void {
            // List of service keys accepted on their own, null when there are none.
            $table->json('services')->nullable()->after('choices');
        });

        Schema::table('publications', function (Blueprint $table): void {
            // Set when the person who published asked every visitor again, and why.
            $table->string('ask_again_reason', 1000)->nullable()->after('decline_reason');
        });
    }

    public function down(): void
    {
        Schema::table('publications', fn (Blueprint $table) => $table->dropColumn('ask_again_reason'));
        Schema::table('consent_records', fn (Blueprint $table) => $table->dropColumn('services'));
    }
};
