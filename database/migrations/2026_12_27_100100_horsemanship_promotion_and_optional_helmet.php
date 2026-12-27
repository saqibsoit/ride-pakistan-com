<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Horsemanship Day (decided 2026-12-27): PKR 10,000 on promotion instead of
 * PKR 15,000, and the riding helmet is optional. Only touches the known
 * price and the known sentences; anything an admin wrote stays. Orders keep
 * the price they were booked at.
 */
return new class extends Migration
{
    private const NORMAL = 1_500_000;

    private const PROMOTION = 1_000_000;

    public function up(): void
    {
        $event = DB::table('ride_events')->where('slug', 'horsemanship')->first(['id', 'blocks']);

        if ($event === null) {
            return;
        }

        DB::table('ride_event_tiers')
            ->where('ride_event_id', $event->id)
            ->whereNull('promotion_price_minor')
            ->whereIn('price_minor', [self::NORMAL, self::PROMOTION])
            ->update(['price_minor' => self::NORMAL, 'promotion_price_minor' => self::PROMOTION]);

        $blocks = json_decode((string) $event->blocks, true);

        if (! is_array($blocks)) {
            return;
        }

        foreach ($blocks as &$block) {
            if (($block['type'] ?? null) === 'ride' && is_string($block['data']['text'] ?? null)) {
                $block['data']['text'] = str_replace('any equipment except a helmet.', 'any equipment. A riding helmet is optional.', $block['data']['text']);
            }

            foreach (['bring' => 'items', 'included' => 'not_included'] as $type => $list) {
                if (($block['type'] ?? null) === $type && is_array($block['data'][$list] ?? null)) {
                    $block['data'][$list] = array_map(fn (mixed $item): mixed => match ($item) {
                        'Riding helmet' => 'Riding helmet (optional)',
                        'Riding helmet (please bring your own)' => 'Riding helmet (optional, please bring your own)',
                        default => $item,
                    }, $block['data'][$list]);
                }
            }
        }
        unset($block);

        DB::table('ride_events')->where('id', $event->id)->update(['blocks' => json_encode($blocks, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
    }

    public function down(): void
    {
        // Content: edited in the admin from here on.
    }
};
