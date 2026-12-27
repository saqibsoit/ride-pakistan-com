<?php

declare(strict_types=1);

use App\Actions\Events\SaveEventOccurrence;
use App\Actions\Slots\GenerateSlots;
use App\Enums\LessonClosure;
use App\Enums\SlotStatus;
use App\Models\Booking;
use App\Models\Product;
use App\Models\RideEvent;
use App\Models\ScheduleRule;
use App\Models\Slot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

/*
| Lesson times and package riding (decided 2026-12-27). The migration runs
| ChangeLessonTimes with the real times. Prefix: `clt`.
*/

function cltMigrate(): void
{
    (require database_path('migrations/2026_12_27_140000_change_lesson_times_and_package_riding.php'))->up();
}

/** @return list<string> "D H:i-H:i status" of the future lessons, in order */
function cltLessons(): array
{
    return Slot::query()->lessons()->where('starts_at', '>', now())->orderBy('starts_at')->get()
        ->map(fn (Slot $s): string => $s->localStartsAt()->format('D H:i').'-'.$s->ends_at->setTimezone('Asia/Karachi')->format('H:i').' '.$s->status->value)->all();
}

beforeEach(function (): void {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-28 07:00', 'Asia/Karachi')); // a Monday

    foreach ([1, 6] as $day) {
        foreach ([['08:00', '10:00'], ['15:00', '17:00']] as [$start, $end]) {
            ScheduleRule::factory()->create(['day_of_week' => $day, 'start_time' => $start, 'end_time' => $end]);
        }
    }

    app(GenerateSlots::class)->handle();
});

it('moves every lesson to 10–12 and 1–3, once', function (): void {
    expect(array_slice(cltLessons(), 0, 4))->toBe(['Mon 08:00-10:00 open', 'Mon 15:00-17:00 open', 'Sat 08:00-10:00 open', 'Sat 15:00-17:00 open']);

    cltMigrate();
    $lessons = cltLessons();
    cltMigrate();

    expect(array_slice($lessons, 0, 4))->toBe(['Mon 10:00-12:00 open', 'Mon 13:00-15:00 open', 'Sat 10:00-12:00 open', 'Sat 13:00-15:00 open'])
        ->and(implode(' ', $lessons))->not->toContain(' 08:00')->not->toContain(' 15:00-')
        ->and(cltLessons())->toBe($lessons)
        ->and(ScheduleRule::query()->orderBy('id')->get()->map(fn (ScheduleRule $r): string => $r->day_of_week.' '.substr((string) $r->start_time, 0, 5))->all())
        ->toBe(['1 10:00', '1 13:00', '6 10:00', '6 13:00']);
});

it('keeps a booked lesson at its time', function (): void {
    $slot = Slot::query()->lessons()->orderBy('starts_at')->firstOrFail();
    $booking = Booking::factory()->for($slot)->create();

    cltMigrate();

    expect($booking->refresh()->slot->localStartsAt()->format('D H:i'))->toBe('Mon 08:00')
        ->and(array_slice(cltLessons(), 0, 3))->toBe(['Mon 08:00-10:00 open', 'Mon 10:00-12:00 open', 'Mon 13:00-15:00 open']);
});

it('replaces the closed lessons of an event day with closed ones, and leaves the event alone', function (): void {
    $local = CarbonImmutable::parse('2027-01-02 10:00', 'Asia/Karachi');
    $date = app(SaveEventOccurrence::class)->create(RideEvent::factory()->published()->create(), $local, $local->setTime(13, 15), 7, LessonClosure::Day, User::factory()->admin()->create());

    expect(array_slice(cltLessons(), 2, 2))->toBe(['Sat 08:00-10:00 closed', 'Sat 15:00-17:00 closed']);

    cltMigrate();

    expect(array_slice(cltLessons(), 2, 2))->toBe(['Sat 10:00-12:00 closed', 'Sat 13:00-15:00 closed'])
        ->and(Slot::query()->where('closed_for_slot_id', $date->id)->count())->toBe(2)
        ->and($date->refresh()->localStartsAt()->format('H:i'))->toBe('10:00')
        ->and($date->status)->toBe(SlotStatus::Open);
});

it('leaves other times and rewritten package texts alone', function (): void {
    ScheduleRule::query()->update(['start_time' => '09:00:00', 'end_time' => '11:00:00']);
    $own = Product::factory()->create(['type' => 'package', 'whats_included' => ['Guided Arena Riding Lessons']]);
    $shipped = Product::factory()->create(['type' => 'package', 'whats_included' => ['Grooming', 'A ride, mostly on the trail (arena work on request)']]);
    $single = Product::factory()->create(['type' => 'single', 'whats_included' => ['A ride, mostly on the trail (arena work on request)']]);
    cltMigrate();

    expect(ScheduleRule::query()->pluck('start_time')->map(fn ($t): string => substr((string) $t, 0, 5))->unique()->values()->all())->toBe(['09:00'])
        ->and($own->refresh()->whats_included)->toBe(['Guided Arena Riding Lessons'])
        ->and($shipped->refresh()->whats_included)->toBe(['Grooming', 'Riding lessons in the arena, then out on the trail once your trainer is confident you’re ready'])
        ->and($single->refresh()->whats_included)->toBe(['A ride, mostly on the trail (arena work on request)']);
});

it('says packages start in the arena, and single sessions ride the trail', function (): void {
    $this->seed();

    foreach (['8-class-package', '16-class-package'] as $slug) {
        $this->get('/sessions/'.$slug)->assertOk()->assertSee('Your classes begin in the arena')->assertDontSee('Mostly trail riding in the open');
    }

    $this->get('/sessions/single-session')->assertOk()->assertSee('Mostly trail riding in the open')->assertDontSee('Your classes begin in the arena');
});
