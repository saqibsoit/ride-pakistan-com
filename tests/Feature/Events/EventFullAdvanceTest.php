<?php

declare(strict_types=1);

use App\Actions\Booking\FulfilOrder;
use App\Actions\Events\CreateBalanceCheckout;
use App\Actions\Events\CreateEventOrder;
use App\Actions\Payments\CreateStripeCheckout;
use App\Enums\EventPaymentMode;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\RunSheetPayment;
use App\Exceptions\BookingRejected;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\RideEvents\Pages\CreateRideEvent;
use App\Models\Booking;
use App\Models\Order;
use App\Models\OrderBalance;
use App\Models\Payment;
use App\Models\RideEvent;
use App\Models\User;
use App\Notifications\OrderConfirmed;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/*
| Any advance from 1 % to 100 % (decided 2026-12-25). 100 % is full payment:
| one charge, no balance, "Paid in full". Helpers are prefixed `fa`.
*/

function faOrder(RideEvent $event, int $people = 1): Order
{
    return app(CreateEventOrder::class)->handle(User::factory()->create(), $event, eventDate($event)->id, eventPeople($event, $people));
}

function faMail(Order $order): string
{
    return (string) (new OrderConfirmed($order->refresh()))->toMail($order->user)->render();
}

it('accepts 1 to 100 in the admin and saves 100 as full payment', function (int $percent, bool $valid): void {
    $this->actingAs(User::factory()->admin()->withMfa()->create());

    $form = Livewire::test(CreateRideEvent::class)->fillForm([
        'title' => 'Advance test', 'slug' => 'advance-test',
        'payment_mode' => EventPaymentMode::Deposit->value,
        'deposit_percent' => $percent, 'non_refundable_percent' => 50,
        'cancellation_cutoff_days' => 7, 'min_per_booking' => 1, 'booking_closes_hours' => 24,
    ])->call('create');

    if (! $valid) {
        $form->assertHasFormErrors(['deposit_percent']);

        return;
    }

    $form->assertHasNoFormErrors();
    $event = RideEvent::query()->where('slug', 'advance-test')->firstOrFail();

    expect($event->payment_mode)->toBe($percent === 100 ? EventPaymentMode::Full : EventPaymentMode::Deposit)
        ->and($event->depositPercent())->toBe($percent === 100 ? null : $percent);
})->with([[0, false], [1, true], [50, true], [99, true], [100, true], [101, false]]);

it('charges 100 % once by card, with no balance anywhere', function (): void {
    Notification::fake();
    $order = faOrder(RideEvent::factory()->published()->deposit(100)->create(), 2);
    app(CreateStripeCheckout::class)->handle($order);

    $items = fakeStripe()->created[0]['params']['line_items'];
    $charged = array_sum(array_map(fn (array $l): int => $l['quantity'] * $l['price_data']['unit_amount'], $items));

    expect($charged)->toBe(2_000_000)
        ->and(json_encode($items))->not->toContain('eposit')->not->toContain('alance');

    completeCardPayment($this, $order);
    $order->refresh();

    expect($order->status)->toBe(OrderStatus::Paid)
        ->and($order->amount_minor)->toBe(2_000_000)
        ->and($order->balance_minor)->toBe(0)
        ->and($order->deposit_percent)->toBeNull()
        ->and(OrderBalance::query()->count())->toBe(0)
        ->and(Payment::query()->where('order_id', $order->id)->count())->toBe(1)
        ->and(fakeStripe()->created)->toHaveCount(1)
        ->and(RunSheetPayment::for(Booking::query()->where('order_id', $order->id)->firstOrFail()))->toBe(RunSheetPayment::Paid)
        ->and(fn () => app(CreateBalanceCheckout::class)->handle($order))->toThrow(BookingRejected::class);
});

it('says paid in full, or deposit and balance, in the email and the admin order', function (int $percent, PaymentMethod $method): void {
    Notification::fake();
    $order = faOrder(RideEvent::factory()->published()->deposit($percent)->create());
    $order->forceFill(['payment_method' => $method])->save();
    app(FulfilOrder::class)->handle($order);
    $mail = faMail($order);

    $this->actingAs(User::factory()->admin()->withMfa()->create());
    $admin = Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()]);

    if ($percent === 100) {
        expect($mail)->toContain('Paid in full')->not->toContain('Deposit paid')->not->toContain('Balance still to pay')
            ->and($order->balance()->exists())->toBeFalse();
        $admin->assertSee('Paid in full')->assertDontSee('% deposit');
    } else {
        expect($mail)->toContain('Deposit paid')->toContain('Balance still to pay')->not->toContain('Paid in full')
            ->and($order->balance->amount_minor)->toBe(500_000);
        $admin->assertSee('50% deposit PKR 5,000')->assertSee('PKR 5,000');
    }
})->with([50, 100])->with([PaymentMethod::Card, PaymentMethod::BankTransfer]);

it('shows the whole price and no deposit at checkout for a 100 % advance', function (): void {
    $event = RideEvent::factory()->published()->deposit(100)->create(['slug' => 'full-day']);
    $order = faOrder($event);

    $this->actingAs($order->user)->get('/checkout/'.$order->reference)->assertOk()
        ->assertSee('PKR 10,000')->assertDontSee('Deposit to pay now')->assertDontSee('Balance PKR');
    $this->get('/events/full-day')->assertOk()
        ->assertSee('Pay in full when you book')->assertDontSee('100%')->assertDontSee('deposit to book');
});

it('treats a deposit that rounds up to the whole price as paid in full', function (): void {
    Notification::fake();
    $event = RideEvent::factory()->published()->deposit(99)->create();
    $event->tiers()->firstOrFail()->update(['price_minor' => 1_000]); // PKR 10: 99 % rounds up to PKR 10
    $order = faOrder($event);
    app(FulfilOrder::class)->handle($order);

    expect($order->refresh()->balance_minor)->toBe(0)
        ->and($order->takesDeposit())->toBeFalse()
        ->and($order->balance()->exists())->toBeFalse()
        ->and(faMail($order))->toContain('Paid in full')->not->toContain('Deposit paid');
});
