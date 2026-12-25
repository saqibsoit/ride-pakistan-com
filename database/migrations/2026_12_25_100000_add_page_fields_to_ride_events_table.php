<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Event page hero texts and the "riders per day" switch (decided
 * 2026-12-25). Nullable or defaulted, so the release before this one keeps
 * working on the migrated table. The new sections live in `blocks`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ride_events', function (Blueprint $table): void {
            $table->string('hero_eyebrow', 60)->nullable()->after('status');
            $table->string('hero_heading', 60)->nullable()->after('hero_eyebrow');
            $table->string('hero_intro', 250)->nullable()->after('hero_heading');
            $table->boolean('show_group_size')->default(false)->after('waitlist_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('ride_events', function (Blueprint $table): void {
            $table->dropColumn(['hero_eyebrow', 'hero_heading', 'hero_intro', 'show_group_size']);
        });
    }
};
