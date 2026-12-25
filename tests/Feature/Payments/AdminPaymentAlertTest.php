<?php

declare(strict_types=1);

use App\Actions\Events\CreateBalanceCheckout;
use App\Actions\Events\CreateEventOrder;
use App\Actions\Payments\CreateStripeCheckout;
use App\Enums\PaymentMethod;
use App\Events\OrderPaid;
use App\Models\Order;
use App\Models\RideEvent;
use App\Models\User;
use App\Notifications\NewPaidBooking;
use App\Notifications\OrderConfirmed;
use Illuminate\Support\Facades\Notification;
use Tests\Support\FakeStripeGateway;

/*
| "New paid booking" to the admins (decided 2026-12-26). Helpers are
| prefixed `apa`.
*/

function apaOrder(?int $deposit = null, int $people = 2): Order
{
    $event = $deposit === null
        ? RideEvent::factory()->published()->create(['title' => 'Horsemanship Day'])
        : RideEvent::factory()->published()->deposit($deposit)->create(['title' => 'Horsemanship Day']);

    return app(CreateEventOrder::class)->handle(User::factory()->create(['name' => 'Sara Ali']), $event, eventDate($event)->id, eventPeople($event, $people));
}

function apaMail(Order $order, User $admin): string
{
    return (string) (new NewPaidBooking($order->refresh()))->toMail($admin)->render();
}

it('emails every admin once when a card payment arrives, never staff', function (): void {
    Notification::fake();
    [$a, $b] = User::factory()->admin()->count(2)->create()->all();
    $staff = User::factory()->staff()->create();
    $order = apaOrder();

    app(CreateStripeCheckout::class)->handle($order);
    Notification::assertNotSentTo($a, NewPaidBooking::class); // nothing before the money is in
    completeCardPayment($this, $order);
    event(new OrderPaid($order->refresh())); // a repeat

    Notification::assertSentToTimes($a, NewPaidBooking::class, 1);
    Notification::assertSentToTimes($b, NewPaidBooking::class, 1);
    Notification::assertNotSentTo($staff, NewPaidBooking::class);
    Notification::assertNotSentTo($order->user, NewPaidBooking::class);
    Notification::assertSentToTimes($order->user, OrderConfirmed::class, 1);
});

it('says who booked what, when, for how many and how much', function (): void {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $order = apaOrder();
    $order->forceFill(['contact_name' => 'Sara [x](https://evil.example)', 'contact_whatsapp' => '+923001234567'])->save();
    app(CreateStripeCheckout::class)->handle($order);
    completeCardPayment($this, $order);

    $html = apaMail($order, $admin);

    expect($html)->toContain('New paid booking')->toContain($order->reference)->toContain('Horsemanship Day')
        ->toContain('+923001234567')->toContain('PKR 20,000')->toContain('2: ')
        ->toContain($order->bookings()->firstOrFail()->slot->dateRangeLabel())
        ->toContain('/orders/')
        ->not->toContain('href="https://evil.example"')->not->toContain('Still to pay');
});

it('tells admins about a deposit and later the balance paid online', function (): void {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $order = apaOrder(50, 1);
    app(CreateStripeCheckout::class)->handle($order);
    completeCardPayment($this, $order);

    expect(apaMail($order, $admin))->toContain('PKR 5,000 deposit')->toContain('Still to pay');

    app(CreateBalanceCheckout::class)->handle($order->refresh());
    $balance = $order->balance()->firstOrFail();
    $payload = (string) json_encode(FakeStripeGateway::event('checkout.session.completed', [
        'id' => 'cs_test_balance', 'object' => 'checkout.session', 'status' => 'complete', 'payment_status' => 'paid',
        'client_reference_id' => 'balance:'.$balance->id, 'metadata' => ['kind' => 'balance', 'reference' => $order->reference],
        'amount_total' => $balance->amount_minor, 'currency' => 'pkr', 'payment_intent' => 'pi_balance',
    ]));
    $this->call('POST', '/webhooks/stripe', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => FakeStripeGateway::sign($payload)], content: $payload)->assertOk();

    Notification::assertSentToTimes($admin, NewPaidBooking::class, 2);
    Notification::assertSentTo($admin, NewPaidBooking::class, fn (NewPaidBooking $n): bool => $n->balance?->is($balance) === true
        && str_starts_with((string) $n->toMail($admin)->subject, 'Balance paid: ')
        && str_contains((string) $n->toMail($admin)->render(), 'PKR 5,000 balance'));
});

it('alerts for covered orders and not for approved bank transfers', function (PaymentMethod $method, int $times): void {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $order = apaOrder();
    $order->forceFill(['payment_method' => $method])->save();

    event(new OrderPaid($order));

    Notification::assertSentToTimes($admin, NewPaidBooking::class, $times);

    if ($method === PaymentMethod::Discounts) {
        expect(apaMail($order, $admin))->toContain('Covered by gift voucher or account credit');
    }
})->with([[PaymentMethod::Discounts, 1], [PaymentMethod::BankTransfer, 0]]);
