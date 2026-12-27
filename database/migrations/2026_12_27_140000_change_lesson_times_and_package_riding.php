<?php

declare(strict_types=1);

use App\Actions\Slots\ChangeLessonTimes;
use App\Support\PageCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Decided 2026-12-27: lessons (single, private and packages) run 10:00 to
 * 12:00 and 13:00 to 15:00, instead of 08:00 to 10:00 and 15:00 to 17:00.
 * Packages ride in the arena until the trainer is confident the rider is
 * ready for the trail: the shipped "Your booking includes" line says so
 * (a line an admin rewrote stays).
 */
return new class extends Migration
{
    private const RIDE_OLD = 'A ride, mostly on the trail (arena work on request)';

    private const RIDE_NEW = 'Riding lessons in the arena, then out on the trail once your trainer is confident you’re ready';

    public function up(): void
    {
        app(ChangeLessonTimes::class)->handle([
            ['from' => ['08:00:00', '10:00:00'], 'to' => ['10:00:00', '12:00:00']],
            ['from' => ['15:00:00', '17:00:00'], 'to' => ['13:00:00', '15:00:00']],
        ]);

        foreach (DB::table('products')->where('type', 'package')->get(['id', 'whats_included']) as $product) {
            $items = json_decode((string) $product->whats_included, true);

            if (is_array($items) && in_array(self::RIDE_OLD, $items, true)) {
                DB::table('products')->where('id', $product->id)->update([
                    'whats_included' => json_encode(array_map(fn (mixed $item): mixed => $item === self::RIDE_OLD ? self::RIDE_NEW : $item, $items), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ]);
            }
        }

        app(PageCache::class)->invalidate();
    }

    public function down(): void
    {
        // Schedule and content: edited in the admin from here on.
    }
};
