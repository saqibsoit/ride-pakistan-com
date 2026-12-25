<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Models\Slot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * An event's dates to come in a few words (decided 2026-12-25), worked out
 * from the dates themselves so the page never contradicts them: "Any
 * Saturday or Sunday, 2 – 31 January 2027", "10:00 AM – 1:15 PM" and
 * "Only 7 riders per day". Pakistan time.
 */
final class EventSchedule
{
    /** @var list<array{start: CarbonImmutable, end: CarbonImmutable}> */
    private readonly array $days;

    private readonly int $capacity;

    /**
     * @param  Collection<int, Slot>  $dates  in date order
     */
    public function __construct(Collection $dates)
    {
        $this->days = array_values($dates->map(fn (Slot $d): array => [
            'start' => CarbonImmutable::instance($d->localStartsAt()),
            'end' => CarbonImmutable::instance($d->localEndsAt()),
        ])->all());
        $this->capacity = (int) $dates->max('capacity');
    }

    /** "2 – 31 January 2027", "30 January – 6 February 2027" or "Sat 2 January 2027"; empty without dates. */
    public function range(): string
    {
        if ($this->days === []) {
            return '';
        }

        $first = $this->days[0]['start'];
        $last = $this->days[count($this->days) - 1]['end'];

        return match (true) {
            $first->isSameDay($last) => $first->format('D j F Y'),
            $first->isSameMonth($last) => $first->format('j').' – '.$last->format('j F Y'),
            $first->isSameYear($last) => $first->format('j F').' – '.$last->format('j F Y'),
            default => $first->format('j F Y').' – '.$last->format('j F Y'),
        };
    }

    /** Every Saturday and Sunday between the first and the last date is a date, and nothing else is. */
    public function isEveryWeekend(): bool
    {
        if (count($this->days) < 3) {
            return false;
        }

        $dates = array_values(array_unique(array_map(fn (array $d): string => $d['start']->toDateString(), $this->days)));
        $day = $this->days[0]['start']->startOfDay();
        $last = $this->days[count($this->days) - 1]['start'];
        $weekend = [];

        while ($day->lessThanOrEqualTo($last)) {
            if ($day->isWeekend()) {
                $weekend[] = $day->toDateString();
            }

            $day = $day->addDay();
        }

        return $dates === $weekend;
    }

    /** "10:00 AM – 1:15 PM" when every date has these times on a single day, else empty. */
    public function hours(): string
    {
        $hours = array_unique(array_map(
            fn (array $d): string => $d['start']->isSameDay($d['end']) ? $d['start']->format('g:i A').' – '.$d['end']->format('g:i A') : '',
            $this->days,
        ));

        return count($hours) === 1 ? reset($hours) : '';
    }

    /** The key facts: "Any Saturday or Sunday, 2 – 31 January 2027, 10:00 AM – 1:15 PM". */
    public function sentence(): string
    {
        return implode(', ', array_filter([$this->isEveryWeekend() ? 'Any Saturday or Sunday' : '', $this->range(), $this->hours()]));
    }

    /**
     * The hero line, one entry per part.
     *
     * @return list<string>
     */
    public function heroParts(bool $withGroupSize): array
    {
        return array_values(array_filter([
            $this->isEveryWeekend() ? 'Any Saturday or Sunday' : '',
            $this->range(),
            $this->hours(),
            $withGroupSize && $this->capacity > 0 ? 'Only '.$this->riders().' per day' : '',
        ]));
    }

    /** "Maximum 7 riders per day". */
    public function groupSize(): string
    {
        return $this->capacity > 0 ? 'Maximum '.$this->riders().' per day' : '';
    }

    private function riders(): string
    {
        return $this->capacity.' '.($this->capacity === 1 ? 'rider' : 'riders');
    }
}
