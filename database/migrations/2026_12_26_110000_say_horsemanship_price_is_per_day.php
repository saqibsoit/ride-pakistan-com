<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Customers read Horsemanship Day's price as covering the whole month
 * (decided 2026-12-26). Says it is per day, unless an admin already wrote
 * something there. Does nothing without the event.
 */
return new class extends Migration
{
    private const TEXTS = [
        'price_unit' => 'per person, per day',
        'price_note' => 'Each date is a separate one-day event. The price covers the one day you choose.',
    ];

    public function up(): void
    {
        $event = DB::table('ride_events')->where('slug', 'horsemanship')->first(['id', 'page_texts']);

        if ($event === null) {
            return;
        }

        $texts = json_decode((string) $event->page_texts, true);
        $texts = [...self::TEXTS, ...(is_array($texts) ? $texts : [])];

        DB::table('ride_events')->where('id', $event->id)->update(['page_texts' => json_encode($texts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
    }

    public function down(): void
    {
        // Content: edited in the admin from here on.
    }
};
