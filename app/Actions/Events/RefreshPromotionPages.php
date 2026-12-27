<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Events\PublicContentChanged;
use App\Models\RideEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Public pages are cached whole, so when a promotion starts or ends on its
 * own the cache is cleared (decided 2026-12-27). Runs every minute and looks
 * back to its last run, so a missed minute is caught up. What is charged
 * never depends on this: prices are worked out when they are read.
 */
final class RefreshPromotionPages
{
    private const LAST_RUN = 'events.promotions.checked_at';

    public function handle(): bool
    {
        $now = CarbonImmutable::now();
        $last = Cache::get(self::LAST_RUN);
        $since = is_string($last) ? CarbonImmutable::parse($last) : $now->subHour();

        $changed = RideEvent::query()
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->where('promotion_starts_at', '>', $since)->where('promotion_starts_at', '<=', $now))
                ->orWhere(fn (Builder $q) => $q->where('promotion_ends_at', '>', $since)->where('promotion_ends_at', '<=', $now)))
            ->exists();

        if ($changed) {
            PublicContentChanged::dispatch();
        }

        Cache::forever(self::LAST_RUN, $now->toIso8601String());

        return $changed;
    }
}
