<?php

declare(strict_types=1);

use App\Filament\Resources\RideEvents\Pages\EditRideEvent;
use App\Models\RideEvent;
use App\Models\User;
use App\Support\Events\EventPageTexts;
use Livewire\Livewire;

/*
| Rewording the event page from the admin (decided 2026-12-26).
*/

/** An event that shows every part of the page the texts belong to. */
function eptEvent(): RideEvent
{
    $event = RideEvent::factory()->published()->create([
        'slug' => 'texts',
        'summary' => 'The card sentence.',
        'hero_intro' => 'The hero sentence.',
        'description' => 'Long text.',
        'show_group_size' => true,
        'video_url' => 'https://example.com/v',
        'gallery' => [['image' => 'camp.jpg', 'alt' => 'Horse']],
        'blocks' => [
            ['type' => 'programme', 'data' => ['heading' => 'Hour by hour', 'items' => [['time' => '10:00', 'activity' => 'Start']]]],
            ['type' => 'included', 'data' => ['included' => ['Lesson'], 'not_included' => ['Lunch']]],
            ['type' => 'dress_code', 'data' => ['items' => ['Boots']]],
            ['type' => 'bring', 'data' => ['items' => ['Water']]],
            ['type' => 'requirements', 'data' => ['level' => 'Any', 'age' => '12+', 'fitness' => 'Normal']],
            ['type' => 'location', 'data' => ['text' => 'Past the gate.']],
            ['type' => 'faq', 'data' => ['heading' => 'Good to know', 'items' => [['question' => 'Rain?', 'answer' => 'We move.']]]],
        ],
    ]);
    eventDate($event, capacity: 7);
    eventDate(RideEvent::factory()->published()->create(['slug' => 'other']));

    return $event;
}

it('shows no generated price and date sentence, and hides the details text when empty', function (): void {
    $event = eptEvent();

    $this->get('/events/texts')->assertOk()
        ->assertDontSee('It costs')
        ->assertDontSee('border-saddle', false)
        ->assertSeeInOrder(['Hour by hour', 'The details', 'Where', 'When', 'Price', 'Good to know', 'Choose your date'])
        ->assertSee('Reserve your spot')->assertSee('Only 7 riders per day');

    $event->update(['page_texts' => ['details_intro' => 'My own words.']]);
    $this->get('/events/texts')->assertOk()->assertSee('My own words.')->assertDontSee('It costs');
});

it('saves every page text from the admin and shows it on the page', function (): void {
    $event = eptEvent();
    $event->tiers()->update(['promotion_price_minor' => 100]); // its label shows during a promotion
    $this->actingAs(User::factory()->admin()->withMfa()->create());
    $texts = [];

    foreach (array_keys(EventPageTexts::DEFAULTS) as $n => $key) {
        $texts[$key] = 'Own text '.($n + 100);
    }

    // The "see dates" button only shows when nothing can be booked.
    $form = Livewire::test(EditRideEvent::class, ['record' => $event->slug]);
    $form->fillForm(collect($texts)->mapWithKeys(fn (string $v, string $k): array => ['page_texts.'.$k => $v])->all())
        ->call('save')->assertHasNoFormErrors();

    expect($event->refresh()->page_texts)->toEqual($texts);

    auth()->logout();
    $page = $this->get('/events/texts')->assertOk();

    foreach (array_diff_key($texts, ['see_dates_button' => 1]) as $text) {
        $page->assertSee($text);
    }

    foreach (['Reserve your spot', 'Book this date', 'What to wear', 'The details', 'Only 7 riders per day'] as $default) {
        $page->assertDontSee($default);
    }
});

it('stores only known, filled texts and falls back to the default', function (): void {
    $event = RideEvent::factory()->create(['page_texts' => ['when_label' => ' Dates ', 'price_label' => '  ', 'unknown' => 'x', 'age_label' => null]]);

    expect($event->refresh()->page_texts)->toBe(['when_label' => 'Dates'])
        ->and($event->pageText('when_label'))->toBe('Dates')
        ->and($event->pageText('price_label'))->toBe('Price');

    $event->update(['page_texts' => ['when_label' => '']]);
    expect($event->refresh()->page_texts)->toBeNull()->and($event->pageText('when_label'))->toBe('When');
});

it('escapes page texts', function (): void {
    eptEvent()->update(['page_texts' => ['details_intro' => '<script>bad()</script>', 'reserve_button' => '<b>Go</b>']]);

    $this->get('/events/texts')->assertOk()->assertDontSee('<script>bad()', false)->assertDontSee('<b>Go</b>', false);
});

it('says the price is per day wherever it shows, once set', function (): void {
    $event = eptEvent();
    $note = 'Each date is a separate one-day event. The price covers the one day you choose.';
    $this->get('/events/texts')->assertOk()->assertSee('per person')->assertDontSee('per person, per day')->assertDontSee($note);

    $event->update(['slug' => 'horsemanship', 'page_texts' => ['when_label' => 'Dates']]);
    (require database_path('migrations/2026_12_26_110000_say_horsemanship_price_is_per_day.php'))->up();

    expect($event->refresh()->page_texts)->toEqual(['when_label' => 'Dates', 'price_unit' => 'per person, per day', 'price_note' => $note]);

    $page = (string) $this->get('/events/horsemanship')->assertOk()->getContent();
    expect(substr_count($page, $note))->toBe(2)
        ->and(substr_count($page, 'per person, per day'))->toBeGreaterThanOrEqual(3);

    $this->get('/events/horsemanship/book')->assertOk()->assertSee($note);

    foreach (['/', '/events', '/experiences', '/llms.txt'] as $path) {
        $this->get($path)->assertOk()->assertSee('per person, per day');
    }
});

it('keeps price texts an admin already wrote', function (): void {
    $event = RideEvent::factory()->create(['slug' => 'horsemanship', 'page_texts' => ['price_unit' => 'each']]);
    (require database_path('migrations/2026_12_26_110000_say_horsemanship_price_is_per_day.php'))->up();

    expect($event->refresh()->pageText('price_unit'))->toBe('each');
});
