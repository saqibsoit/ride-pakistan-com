<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Editable headings, labels, buttons and lines on event pages (decided
 * 2026-12-26). Nullable, so the release before this one keeps working.
 * "The details" used to open with the short description; it now has its own
 * text, which starts as that description so no page loses it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ride_events', function (Blueprint $table): void {
            $table->json('page_texts')->nullable()->after('blocks');
        });

        foreach (DB::table('ride_events')->whereNotNull('summary')->where('summary', '!=', '')->get(['id', 'summary']) as $event) {
            DB::table('ride_events')->where('id', $event->id)->update([
                'page_texts' => json_encode(['details_intro' => $event->summary], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('ride_events', function (Blueprint $table): void {
            $table->dropColumn('page_texts');
        });
    }
};
