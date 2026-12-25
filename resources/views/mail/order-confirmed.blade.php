<x-mail::message>
# You're booked

@if ($order->payment_method === \App\Enums\PaymentMethod::Discounts)
Your order **{{ $order->reference }}** is confirmed, paid with your gift voucher and/or account credit.
@elseif ($viaTransfer)
Your bank transfer for order **{{ $order->reference }}** has been checked and approved. Thank you.
@else
Thank you. We've received your payment for order **{{ $order->reference }}**.
@endif

<x-mail::table>
| | |
|:--|--:|
@if ($order->discounts->isNotEmpty())
| {{ $order->productName() }} | {{ \App\Support\Money::format($order->subtotal_minor, $order->currency) }} |
@foreach ($order->discounts as $line)
| {{ $line->label }} | − {{ \App\Support\Money::format($line->amount_minor, $order->currency) }} |
@endforeach
| **{{ $order->amount_minor === 0 ? 'Left to pay' : ($event && ! $order->takesDeposit() ? 'Paid in full' : 'Paid') }}** | **{{ \App\Support\Money::format($order->amount_minor, $order->currency) }}** |
@elseif ($event && $order->takesDeposit())
| {{ $order->productName() }} | {{ \App\Support\Money::format($order->priceMinor(), $order->currency) }} |
| **Deposit paid ({{ $order->deposit_percent }}%, non-refundable)** | **{{ \App\Support\Money::format($order->amount_minor, $order->currency) }}** |
| Balance still to pay | {{ \App\Support\Money::format($order->balance_minor, $order->currency) }} |
@elseif ($event)
| {{ $order->productName() }} | {{ \App\Support\Money::format($order->priceMinor(), $order->currency) }} |
| **Paid in full** | **{{ \App\Support\Money::format($order->amount_minor, $order->currency) }}** |
@else
| {{ $order->productName() }} | {{ \App\Support\Money::format($order->amount_minor, $order->currency) }} |
@endif
@if ($order->paid_at)
| Paid (Pakistan time) | {{ $order->paid_at->setTimezone($timezone)->format('j M Y, H:i') }} |
@endif
</x-mail::table>

@if ($bookings->isNotEmpty())
## Your tickets

Show the code at the gate. Staff scan it to check you in.

@foreach ($bookings as $booking)
**{{ $booking->rider->name }}**: {{ $booking->slot->label() }} (Pakistan time)<br>
Ticket **{{ $booking->ticket_code }}** · [Add to Google Calendar]({{ $calendar[$booking->id] }})
@isset($message)
<br><img src="{{ $message->embedData($qr[$booking->id], 'ticket-'.$booking->ticket_code.'.png', 'image/png') }}" alt="QR code for ticket {{ $booking->ticket_code }}" width="180" height="180">
@endisset

@endforeach
The ticket images are also attached, and every ticket is on your booking page (link below). To add the sessions to Apple Calendar or Outlook, open the attached .ics file.
@endif

@if ($order->creditPack)
**Your package:** {{ $order->creditPack->creditsRemaining() }} {{ $order->creditPack->creditsRemaining() === 1 ? 'credit' : 'credits' }} left, valid until {{ $order->creditPack->expires_at->setTimezone($timezone)->format('j M Y') }}. Book sessions from your booking page (link below) or your account.
@endif

@if ($event)
## Your event

@include('mail.partials.event-booking', ['event' => $event])
@if ($event->canPayBalanceOnline())
You can pay the balance online any time before {{ $event->balanceDueAt()?->setTimezone($timezone)->format('D j M, H:i') }} from your booking page (link below).
@endif

@endif
@if ($helmet !== '' && $bookings->isNotEmpty() && ! $event)
## Before you come

**{{ $helmet }}**
@endif

@if ($mapPin !== '' && $bookings->isNotEmpty())
## Where to find us

Here's how to find us at {{ app(\App\Support\BusinessFacts::class)->venueWithLocation() }}:

<x-mail::button :url="$mapPin">
Get directions
</x-mail::button>
@endif

@include('mail.partials.manage-link', ['for' => $order])

The charge comes from {{ $brand }}.

Ride Pakistan
</x-mail::message>
