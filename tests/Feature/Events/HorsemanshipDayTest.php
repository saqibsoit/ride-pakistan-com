<?php

declare(strict_types=1);

use App\Actions\Events\UpdateHorsemanshipDay;
use App\Enums\EventPaymentMode;
use App\Models\RideEvent;
use App\Models\Slot;
use Carbon\CarbonImmutable;

/*
| Horsemanship Day's "Ranch & Trail" copy and the story sections (decided
| 2026-12-25). Helpers are prefixed `hd`.
*/

function hdEvent(): RideEvent
{
    $event = RideEvent::factory()->published()->create([
        'slug' => UpdateHorsemanshipDay::SLUG,
        'title' => 'Horsemanship Day',
        'non_refundable_percent' => 100,
        'max_per_booking' => 7,
        'cover_image' => 'meet.jpg',
        'gallery' => [['image' => 'graze.jpg', 'alt' => 'Horse'], ['image' => 'ride.jpg', 'alt' => 'Man with a Horse']],
        'acknowledgement_text' => 'I’ll wear a cowboy hat and western wear. No hat, no ride.',
        'blocks' => [['type' => 'programme', 'data' => ['items' => [['time' => '12:00', 'activity' => 'Cowboy photo shoot'], ['time' => '01;15', 'activity' => 'Farewell']]]]],
        'questions' => [
            ['key' => 'a', 'label' => 'Riding experience', 'type' => 'select', 'options' => ['Never ridden'], 'scope' => 'attendee', 'required' => true],
            ['key' => 'b', 'label' => 'Dietary needs', 'type' => 'text', 'scope' => 'attendee', 'required' => false],
        ],
    ]);
    $event->tiers()->firstOrFail()->update(['price_minor' => 1_500_000]);

    foreach ([2, 3, 9, 10, 16, 17, 23, 24, 30, 31] as $day) {
        Slot::factory()->forEvent($event)->create([
            'starts_at' => CarbonImmutable::create(2027, 1, $day, 10, 0, 0, 'Asia/Karachi')->utc(),
            'ends_at' => CarbonImmutable::create(2027, 1, $day, 13, 15, 0, 'Asia/Karachi')->utc(),
            'capacity' => 7,
        ]);
    }

    return $event;
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00', 'Asia/Karachi'));
});

it('writes the new copy, keeps the price, dates and rules, and drops the old facts', function (): void {
    $event = hdEvent();
    app(UpdateHorsemanshipDay::class)->handle();
    $event->refresh();

    expect($event->payment_mode)->toBe(EventPaymentMode::Full)
        ->and($event->acknowledgement_text)->toBeNull()
        ->and($event->non_refundable_percent)->toBe(100)
        ->and($event->fromPriceMinor())->toBe(1_500_000)
        ->and($event->occurrences()->count())->toBe(10)
        ->and(array_column($event->questions, 'label'))->toBe(['Riding experience'])
        ->and(mb_strlen((string) $event->meta_title))->toBeLessThanOrEqual(60)
        ->and(mb_strlen((string) $event->meta_description))->toBeLessThanOrEqual(160);

    $page = $this->get('/events/horsemanship')->assertOk()
        ->assertSeeInOrder([
            'Ranch &amp; Trail', 'Any Saturday or Sunday', '2 – 31 January 2027', '10:00 AM – 1:15 PM', 'Only 7 riders per day', 'Reserve your spot',
            'What is this?', 'What will you ride?', 'How the morning flows', 'The Ranch', 'The Trail', 'What you’ll walk away with', 'Who it’s for',
            'The details', 'Maximum 7 riders per day', 'Can I come alone?', 'Choose your date', 'If you cancel, there is no refund.',
        ], false)
        ->assertSee('PKR 15,000')
        ->assertSee('Yashwala Ranch by Ride Pakistan')
        ->assertSee('0334 4554500')
        ->assertSee('graze.jpg', false)->assertSee('ride.jpg', false);

    foreach (['45-minute', '45 minutes', 'photo shoot', '01;15', 'compulsory', 'No hat', 'full day', 'Dietary', 'lunch'] as $gone) {
        $page->assertDontSee($gone, false);
    }

    $graph = collect(jsonLdGraph($page->getContent()));
    expect($graph->where('@type', 'Event'))->toHaveCount(10)
        ->and($graph->firstWhere('@type', 'FAQPage')['mainEntity'])->toHaveCount(5)
        ->and(metaContent($page->getContent(), 'description'))->toContain('Ranch & Trail')->toContain('Alexander Trail');

    $this->get('/events/horsemanship/book')->assertOk()->assertDontSee('cowboy hat')->assertDontSee('Dietary');
});

it('does nothing where the event doesn’t exist', function (): void {
    expect(app(UpdateHorsemanshipDay::class)->handle())->toBeNull();
});

it('hides empty sections and the group size unless it is switched on', function (): void {
    $event = RideEvent::factory()->published()->create(['slug' => 'plain', 'description' => null, 'blocks' => [
        ['type' => 'about', 'data' => ['heading' => 'Our story', 'text' => 'Something real.']],
        ['type' => 'ride', 'data' => ['heading' => null, 'text' => '']],
        ['type' => 'flow', 'data' => ['heading' => null, 'parts' => []]],
        ['type' => 'takeaways', 'data' => ['heading' => null, 'items' => []]],
        ['type' => 'audience', 'data' => ['heading' => null, 'text' => null]],
        ['type' => 'faq', 'data' => ['items' => []]],
    ]]);
    eventDate($event, capacity: 7);

    $this->get('/events/plain')->assertOk()
        ->assertSee('Our story')
        ->assertDontSee('What will you ride?')->assertDontSee('How the morning flows')->assertDontSee('walk away with')
        ->assertDontSee('Who it’s for')->assertDontSee('Questions</h2>', false)
        ->assertDontSee('riders per day');
});

it('uses the event theme on event pages only', function (): void {
    hdEvent();
    $head = (string) $this->get('/events/horsemanship')->getContent();

    expect($head)->toContain('data-theme="ranch"')->toMatch('#rel="preload" href="[^"]*cinzel[^"]*\.woff2"#')->not->toMatch('#rel="preload" href="[^"]*big-shoulders#');
    $this->get('/events')->assertOk()->assertDontSee('data-theme', false);
});
