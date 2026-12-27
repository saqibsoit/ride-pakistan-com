<?php

declare(strict_types=1);

namespace App\Actions\Slots;

use App\Models\ScheduleRule;
use App\Models\Slot;
use Illuminate\Support\Facades\DB;

/**
 * Moves the recurring lesson times: every schedule rule with an old start
 * and end gets the new ones, on its own weekday, and the future slots are
 * generated again.
 *
 * - Slots in use (a booking, hold or order) stay at their old time.
 * - Empty slots an event day closed are replaced too: the generator keeps
 *   closed slots, so they would come back at the old time if the event
 *   date were cancelled. The new ones are created closed.
 * - Slots closed by hand, manual slots and events are not touched.
 */
final class ChangeLessonTimes
{
    public function __construct(
        private readonly GenerateSlots $generate,
        private readonly ScheduleLock $lock,
    ) {}

    /**
     * @param  list<array{from: array{0: string, 1: string}, to: array{0: string, 1: string}}>  $changes  "H:i:s" start and end, Pakistan time
     * @return SlotGenerationResult|null null when no rule had an old time
     */
    public function handle(array $changes): ?SlotGenerationResult
    {
        return $this->lock->run(fn (): ?SlotGenerationResult => DB::transaction(function () use ($changes): ?SlotGenerationResult {
            /** @var array<int, array{0: string, 1: string}> $moves rule id => new times, worked out before any rule changes */
            $moves = [];

            foreach ($changes as ['from' => $from, 'to' => $to]) {
                foreach (ScheduleRule::query()->where('start_time', $from[0])->where('end_time', $from[1])->pluck('id') as $id) {
                    $moves[(int) $id] = $to;
                }
            }

            if ($moves === []) {
                return null;
            }

            foreach ($moves as $id => [$start, $end]) {
                ScheduleRule::query()->whereKey($id)->update(['start_time' => $start, 'end_time' => $end]);
            }

            $closedForEvents = Slot::query()
                ->lessons()
                ->whereIn('schedule_rule_id', array_keys($moves))
                ->whereNotNull('closed_for_slot_id')
                ->where('starts_at', '>', now())
                ->lockForUpdate()
                ->pluck('id');
            $inUse = Slot::query()->whereKey($closedForEvents)->inUse()->pluck('id');

            Slot::query()->whereKey($closedForEvents->diff($inUse))->get()
                ->reject(fn (Slot $slot): bool => $slot->isManual())
                ->each(fn (Slot $slot) => $slot->delete());

            return $this->generate->handle();
        }));
    }
}
