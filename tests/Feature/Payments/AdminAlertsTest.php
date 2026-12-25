<?php

declare(strict_types=1);

use App\Actions\Booking\BookWithCredit;
use App\Actions\Booking\CancelBooking;
use App\Actions\Booking\CreateManualBooking;
use App\Actions\Booking\RescheduleBooking;
use App\Actions\Events\CancelEventBooking;
use App\Actions\Events\CreateEventOrder;
use App\Actions\Events\MarkBalancePaid;
use App\Actions\Payments\CreateStripeCheckout;
use App\Actions\Payments\FlagOrderForReview;
use App\Actions\Vouchers\IssueVoucher;
use App\Enums\BalanceMethod;
use App\Enums\PaymentMethod;
use App\Events\OrderPaid;
use App\Models\CreditPack;
use App\Models\Order;
use App\Models\RideEvent;
use App\Models\Rider;
use App\Models\User;
use App\Models\VoucherOrder;
use App\Notifications\AdminAlert;
use App\Notifications\OrderConfirmed;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/*
| Every admin hears about every payment and booking (decided 2026-12-26).
| Helpers are prefixed `aa`.
*/

function aaOrder(?int $deposit = null, int $people = 2): Order
{
    $factory = RideEvent::factory()->published();
    $event = ($deposit === null ? $factory : $factory->deposit($deposit))->create(['title' => 'Horsemanship Day']);

    return app(CreateEventOrder::class)->handle(User::factory()->create(['name' => 'Sara Ali']), $event, eventDate($event)->id, eventPeople($event, $people));
}

function aaPaidByCard(TestCase $test, Order $order): Order
{
    app(CreateStripeCheckout::class)->handle($order);
    completeCardPayment($test, $order);

    return $order->refresh();
}

/** The one alert with this heading $admin got, rendered. */
function aaMail(User $admin, string $heading): string
{
    $alerts = Notification::sent($admin, AdminAlert::class)->filter(fn (AdminAlert $n): bool => $n->heading === $heading);
    expect($alerts)->toHaveCount(1, 'Expected one "'.$heading.'" alert');

    return html_entity_decode((string) $alerts->first()->toMail($admin)->render());
}

beforeEach(function (): void {
    Notification::fake();
    $this->boss = User::factory()->admin()->create();
});

it('emails every admin once when a card payment arrives, never staff or the customer', function (): void {
    $second = User::factory()->admin()->create();
    $staff = User::factory()->staff()->create();
    $order = aaOrder();

    app(CreateStripeCheckout::class)->handle($order);
    Notification::assertNotSentTo($this->boss, AdminAlert::class); // nothing before the money is in
    completeCardPayment($this, $order);
    event(new OrderPaid($order->refresh())); // a repeat

    Notification::assertSentToTimes($this->boss, AdminAlert::class, 1);
    Notification::assertSentToTimes($second, AdminAlert::class, 1);
    Notification::assertNotSentTo([$staff, $order->user], AdminAlert::class);
    Notification::assertSentToTimes($order->user, OrderConfirmed::class, 1);
});

it('says who booked what, when, for how many and how much, as plain text', function (): void {
    $order = aaOrder();
    $order->forceFill(['contact_name' => 'Sara [x](https://evil.example)', 'contact_whatsapp' => '+923001234567'])->save();
    aaPaidByCard($this, $order);

    expect(aaMail($this->boss, 'New paid booking'))
        ->toContain($order->reference)->toContain('Horsemanship Day')->toContain('+923001234567')
        ->toContain('PKR 20,000, by card')->toContain('2: ')->toContain($order->user->email)
        ->toContain($order->bookings()->firstOrFail()->slot->dateRangeLabel())
        ->not->toContain('href="https://evil.example"')->not->toContain('Still to pay')
        ->and(is_a(AdminAlert::class, ShouldBeEncrypted::class, true))->toBeTrue();
});

it('names the payment method', function (PaymentMethod $method, string $text): void {
    $order = aaOrder();
    $order->forceFill(['payment_method' => $method])->save();
    event(new OrderPaid($order));

    expect(aaMail($this->boss, 'New paid booking'))->toContain($text);
})->with([
    [PaymentMethod::BankTransfer, 'by bank transfer (approved)'],
    [PaymentMethod::Discounts, 'Covered by gift voucher or account credit'],
]);

it('covers a deposit, its balance, and the cancellation with a refund', function (): void {
    $order = aaPaidByCard($this, aaOrder(50, 1));
    expect(aaMail($this->boss, 'New paid booking'))->toContain('PKR 5,000 deposit')->toContain('Still to pay');

    app(MarkBalancePaid::class)->handle($order->balance()->firstOrFail(), $this->boss, BalanceMethod::Cash);
    expect(aaMail($this->boss, 'Balance paid'))->toContain('PKR 5,000 balance, Cash');

    app(CancelEventBooking::class)->handle($order->refresh(), $order->user);
    expect(aaMail($this->boss, 'Booking cancelled'))->toContain('The customer')->toContain('Refund');
});

it('reports a refund', function (): void {
    $event = RideEvent::factory()->published()->create(['non_refundable_percent' => 0]);
    $order = aaPaidByCard($this, app(CreateEventOrder::class)->handle(User::factory()->create(), $event, eventDate($event)->id, eventPeople($event, 1)));
    app(CancelEventBooking::class)->handle($order, $order->user);

    expect(aaMail($this->boss, 'Refund recorded'))->toContain('PKR 10,000 (to the card)')
        ->and(aaMail($this->boss, 'Booking cancelled'))->toContain('PKR 10,000');
});

it('covers a session booked with credits, moved and cancelled', function (): void {
    $user = User::factory()->create();
    $rider = Rider::factory()->for($user)->create(['name' => 'Bilal']);
    CreditPack::factory()->for($user)->create(['credits_total' => 4, 'expires_at' => now()->addDays(60)]);
    $booking = app(BookWithCredit::class)->handle($user, nearSlot(5)->id, [$rider->id])->firstOrFail();
    expect(aaMail($this->boss, 'New booking'))->toContain('Bilal')->toContain('1 package credit');

    $from = $booking->slot->label();
    app(RescheduleBooking::class)->handle($booking, nearSlot(6)->id, $user);
    expect(aaMail($this->boss, 'Booking moved'))->toContain($from)->toContain('The customer');

    app(CancelBooking::class)->handle($booking->refresh(), $user);
    expect(aaMail($this->boss, 'Booking cancelled'))->toContain('Returned to the package');
});

it('covers a booking an admin adds at no charge', function (): void {
    app(CreateManualBooking::class)->handle($this->boss, Rider::factory()->create(), nearSlot(5)->id, reason: 'Guest of the ranch');

    expect(aaMail($this->boss, 'New booking'))->toContain('No charge');
});

it('covers gift vouchers sold', function (): void {
    $order = VoucherOrder::factory()->create();
    app(IssueVoucher::class)->handle($order);

    expect(aaMail($this->boss, 'Gift voucher sold'))->toContain($order->reference);
});

it('asks for attention once per problem, but not for sessions the team cancelled', function (): void {
    $order = aaOrder();
    $flag = app(FlagOrderForReview::class);
    $flag->handle($order, 'slot_cancelled', 'The session was cancelled.');
    Notification::assertNotSentTo($this->boss, AdminAlert::class);

    $flag->handle($order, 'refund_failed', 'The automatic refund failed.');
    $flag->handle($order, 'refund_failed', 'The automatic refund failed.');
    expect(aaMail($this->boss, 'Order needs your attention'))->toContain('The automatic refund failed.');
});
