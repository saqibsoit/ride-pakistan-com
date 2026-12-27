<?php

declare(strict_types=1);

use App\Actions\Events\CreateEventOrder;
use App\Actions\Events\DuplicateRideEvent;
use App\Events\PublicContentChanged;
use App\Filament\Resources\RideEvents\Pages\EditRideEvent;
use App\Filament\Resources\RideEvents\RelationManagers\TiersRelationManager;
use App\Models\RideEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

/*
| Event promotions (decided 2026-12-27): price_minor is the normal price,
| the promotion price is paid while the promotion runs. Prefix: `epp`.
*/

/** @param array<string, mixed> $dates */
function eppEvent(?int $promotion = 1_000_000, array $dates = []): RideEvent
{
    $event = RideEvent::factory()->published()->create(['slug' => 'horsemanship', 'title' => 'Horsemanship Day', ...$dates]);
    $event->tiers()->update(['price_minor' => 1_500_000, 'promotion_price_minor' => $promotion]);
    eventDate($event);

    return $event->refresh();
}

function eppMigrate(): void
{
    (require database_path('migrations/2026_12_27_100100_horsemanship_promotion_and_optional_helmet.php'))->up();
}

it('crosses out the normal price wherever the price shows', function (): void {
    eppEvent();

    foreach (['/', '/events', '/experiences', '/events/horsemanship', '/events/horsemanship/book'] as $path) {
        $this->get($path)->assertOk()->assertSee('Promotion price')->assertSeeInOrder(['<s', 'Normal price: ', 'PKR 15,000', '</s>', 'PKR 10,000'], false);
    }

    $this->get('/events/horsemanship')->assertSee('Promotion price')->assertDontSee('Promotion price until');
    $this->get('/llms.txt')->assertSee('PKR 10,000 per person (promotion, normally PKR 15,000)');
});

it('shows and charges the normal price outside the promotion', function (?int $promotion, array $dates): void {
    $event = eppEvent($promotion, array_map(fn (string $d) => now()->modify($d), $dates));

    foreach (['/', '/events', '/events/horsemanship', '/events/horsemanship/book'] as $path) {
        $this->get($path)->assertOk()->assertSee('PKR 15,000')->assertDontSee('PKR 10,000')->assertDontSee('Normal price')->assertDontSee('Promotion price');
    }

    $order = app(CreateEventOrder::class)->handle(User::factory()->create(), $event, $event->occurrences()->firstOrFail()->id, eventPeople($event, 1));
    expect($order->amount_minor)->toBe(1_500_000);
})->with([
    'no promotion price' => [null, []],
    'promotion price not lower' => [1_500_000, []],
    'not started' => [1_000_000, ['promotion_starts_at' => '+1 hour']],
    'over' => [1_000_000, ['promotion_ends_at' => '-1 minute']],
]);

it('charges the promotion price, and tells search engines the same', function (): void {
    $event = eppEvent(dates: ['promotion_starts_at' => now()->subDay(), 'promotion_ends_at' => now()->addDays(2)]);
    $order = app(CreateEventOrder::class)->handle(User::factory()->create(), $event, $event->occurrences()->firstOrFail()->id, eventPeople($event, 2));

    expect($order->amount_minor)->toBe(2_000_000)->and($order->subtotal_minor)->toBe(2_000_000);

    $page = (string) $this->get('/events/horsemanship')->assertSee($event->promotionLabel())->getContent();
    expect($page)->toMatch('/"price":\s*"?10000/')->not->toMatch('/"price":\s*"?15000/')->toContain('priceValidUntil');
});

it('starts and ends on the minute, and keeps the price of bookings already made', function (): void {
    $this->freezeTime();
    $event = eppEvent(dates: ['promotion_starts_at' => now()->addMinute(), 'promotion_ends_at' => now()->addMinutes(10)]);
    $price = fn (): int => RideEvent::query()->findOrFail($event->id)->fromPriceMinor();

    expect($price())->toBe(1_500_000);
    $this->travel(1)->minutes();
    expect($price())->toBe(1_000_000);

    $order = app(CreateEventOrder::class)->handle(User::factory()->create(), $event, $event->occurrences()->firstOrFail()->id, eventPeople($event, 1));
    $this->travel(9)->minutes();
    expect($price())->toBe(1_500_000)->and($order->refresh()->amount_minor)->toBe(1_000_000);
});

it('names the last full day of the promotion', function (): void {
    $event = RideEvent::factory()->make(['promotion_ends_at' => CarbonImmutable::parse('2027-01-11 00:00', 'Asia/Karachi')->utc()]);

    expect($event->promotionLabel())->toBe('Promotion price until 10 January');
});

it('refreshes the cached pages once when a promotion starts and once when it ends', function (): void {
    $this->freezeTime();
    eppEvent(dates: ['promotion_starts_at' => now()->addMinutes(5), 'promotion_ends_at' => now()->addMinutes(20)]);
    Event::fake([PublicContentChanged::class]);
    $run = function (int $minutes): void {
        $this->travel($minutes)->minutes();
        $this->artisan('events:refresh-promotions')->assertSuccessful();
    };

    $run(0);
    Event::assertNotDispatched(PublicContentChanged::class);
    $run(8); // the exact minute was missed
    $run(1);
    Event::assertDispatchedTimes(PublicContentChanged::class, 1);
    $run(11);
    $run(1);
    Event::assertDispatchedTimes(PublicContentChanged::class, 2);
});

it('lets an admin set and remove the promotion price, and refuses one that is not lower', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    Filament::setCurrentPanel('admin');
    $event = eppEvent(null);
    $tier = $event->tiers()->firstOrFail();
    $page = fn () => Livewire::test(TiersRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EditRideEvent::class]);
    $edit = TestAction::make('edit')->table($tier);

    $page()->callAction($edit, ['promotion_price_minor' => 10_000])->assertHasNoFormErrors();
    expect($tier->refresh()->only(['price_minor', 'promotion_price_minor']))->toBe(['price_minor' => 1_500_000, 'promotion_price_minor' => 1_000_000]);

    $page()->assertSee('PKR 10,000 (running)');
    $page()->callAction($edit, ['promotion_price_minor' => 15_000])->assertHasFormErrors(['promotion_price_minor']);
    $page()->callAction($edit, ['promotion_price_minor' => null])->assertHasNoFormErrors();
    expect($tier->refresh()->promotion_price_minor)->toBeNull();
});

it('lets an admin set the dates in Pakistan time and the label, and refuses an end before the start', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    Filament::setCurrentPanel('admin');
    $event = eppEvent();
    $page = fn () => Livewire::test(EditRideEvent::class, ['record' => $event->getRouteKey()]);

    $page()->fillForm(['promotion_starts_at' => '2027-01-02 00:00', 'promotion_ends_at' => '2027-01-11 00:00', 'page_texts.promotion_label' => 'New year sale'])->call('save')->assertHasNoFormErrors();
    expect($event->refresh()->promotion_starts_at?->toDateTimeString())->toBe('2027-01-01 19:00:00')
        ->and($event->promotionLabel())->toBe('New year sale until 10 January');

    $page()->fillForm(['promotion_starts_at' => '2027-01-12 00:00', 'promotion_ends_at' => '2027-01-11 00:00'])->call('save')->assertHasFormErrors(['promotion_ends_at']);
});

it('copies the event without its promotion', function (): void {
    $copy = app(DuplicateRideEvent::class)->handle(eppEvent(dates: ['promotion_ends_at' => now()->addDay()]), User::factory()->admin()->create());

    expect($copy->tiers()->firstOrFail()->only(['price_minor', 'promotion_price_minor']))->toBe(['price_minor' => 1_500_000, 'promotion_price_minor' => null])
        ->and($copy->promotion_ends_at)->toBeNull();
});

it('puts Horsemanship Day on promotion and makes the helmet optional, keeping admin edits', function (): void {
    $event = eppEvent(null);
    $event->tiers()->update(['price_minor' => 1_000_000]); // as an admin set it by hand
    $event->update(['blocks' => [
        ['type' => 'ride', 'data' => ['text' => 'You don’t need any equipment except a helmet. Enjoy.']],
        ['type' => 'included', 'data' => ['included' => [], 'not_included' => ['Transport', 'Riding helmet (optional & please bring your own)']]],
        ['type' => 'bring', 'data' => ['items' => ['Riding helmet', 'Water bottle']]],
    ]]);
    eppMigrate();
    eppMigrate();
    $blocks = $event->refresh()->blocks;

    expect($event->tiers()->firstOrFail()->only(['price_minor', 'promotion_price_minor']))->toBe(['price_minor' => 1_500_000, 'promotion_price_minor' => 1_000_000])
        ->and($blocks[0]['data']['text'])->toBe('You don’t need any equipment. A riding helmet is optional. Enjoy.')
        ->and($blocks[1]['data']['not_included'])->toBe(['Transport', 'Riding helmet (optional & please bring your own)'])
        ->and($blocks[2]['data']['items'])->toBe(['Riding helmet (optional)', 'Water bottle']);

    expect($event->promotionLabel())->toBe('New Year Sale until 10 January')
        ->and($event->promotion_ends_at?->setTimezone('Asia/Karachi')->toDateTimeString())->toBe('2027-01-11 00:00:00');

    $event->tiers()->update(['price_minor' => 1_200_000, 'promotion_price_minor' => null]);
    eppMigrate();
    expect($event->tiers()->firstOrFail()->price_minor)->toBe(1_200_000);
});
