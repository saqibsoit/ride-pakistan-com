<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Horsemanship Day (decided 2026-12-27): "New Year Sale", PKR 10,000 instead
 * of PKR 15,000 until the end of 10 January 2027 (Pakistan time), and the riding helmet is optional. Only touches the known
 * price and the known sentences; anything an admin wrote stays. Orders keep
 * the price they were booked at.
 */
return new class extends Migration
{
    private const NORMAL = 1_500_000;

    private const PROMOTION = 1_000_000;

    /** 11 January 2027, 00:00 in Pakistan. */
    private const ENDS_AT_UTC = '2027-01-10 19:00:00';

    public function up(): void
    {
        $event = DB::table('ride_events')->where('slug', 'horsemanship')->first(['id', 'blocks', 'page_texts']);

        if ($event === null) {
            return;
        }

        $onPromotion = DB::table('ride_event_tiers')
            ->where('ride_event_id', $event->id)
            ->whereNull('promotion_price_minor')
            ->whereIn('price_minor', [self::NORMAL, self::PROMOTION])
            ->update(['price_minor' => self::NORMAL, 'promotion_price_minor' => self::PROMOTION]);

        if ($onPromotion > 0) {
            $texts = json_decode((string) $event->page_texts, true);

            DB::table('ride_events')->where('id', $event->id)->update([
                'promotion_ends_at' => self::ENDS_AT_UTC,
                'page_texts' => json_encode(['promotion_label' => 'New Year Sale', ...(is_array($texts) ? $texts : [])], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
        }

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
