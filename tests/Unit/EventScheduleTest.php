<?php

declare(strict_types=1);

use App\Models\Slot;
use App\Support\Events\EventSchedule;
use Carbon\CarbonImmutable;

/** @param list<string> $days */
function scheduleOf(array $days, string $from = '10:00', string $to = '13:15', int $capacity = 7): EventSchedule
{
    return new EventSchedule(collect($days)->map(fn (string $day): Slot => new Slot([
        'starts_at' => CarbonImmutable::parse($day.' '.$from, 'Asia/Karachi')->utc(),
        'ends_at' => CarbonImmutable::parse($day.' '.$to, 'Asia/Karachi')->utc(),
        'capacity' => $capacity,
    ])));
}

const JANUARY_WEEKENDS = ['2027-01-02', '2027-01-03', '2027-01-09', '2027-01-10', '2027-01-16', '2027-01-17', '2027-01-23', '2027-01-24', '2027-01-30', '2027-01-31'];

it('says every weekend when each Saturday and Sunday is a date', function (): void {
    $schedule = scheduleOf(JANUARY_WEEKENDS);

    expect($schedule->sentence())->toBe('Any Saturday or Sunday, 2 – 31 January 2027, 10:00 AM – 1:15 PM')
        ->and($schedule->heroParts(true))->toBe(['Any Saturday or Sunday', '2 – 31 January 2027', '10:00 AM – 1:15 PM', 'Only 7 riders per day'])
        ->and($schedule->heroParts(false))->toHaveCount(3)
        ->and($schedule->groupSize())->toBe('Maximum 7 riders per day');
});

it('doesn’t claim every weekend once a date is missing or falls on a weekday', function (): void {
    expect(scheduleOf(array_values(array_diff(JANUARY_WEEKENDS, ['2027-01-10'])))->sentence())->toBe('2 – 31 January 2027, 10:00 AM – 1:15 PM')
        ->and(scheduleOf(['2027-01-02', '2027-01-03', '2027-01-06', '2027-01-09'])->isEveryWeekend())->toBeFalse();
});

it('names a single date, spans months and years, and copes with no dates', function (): void {
    expect(scheduleOf(['2027-01-02'])->range())->toBe('Sat 2 January 2027')
        ->and(scheduleOf(['2027-01-30', '2027-02-06'])->range())->toBe('30 January – 6 February 2027')
        ->and(scheduleOf(['2026-12-26', '2027-01-02'])->range())->toBe('26 December 2026 – 2 January 2027')
        ->and(scheduleOf([])->sentence())->toBe('')
        ->and(scheduleOf([])->heroParts(true))->toBe([]);
});
