@php
    use App\Enums\PaymentMethod;
    use App\Support\Money;

    $covered = $order->payment_method === PaymentMethod::Discounts;
    $rows = array_filter([
        'Order' => $order->reference,
        'Booked' => $order->productName(),
        'Date (Pakistan time)' => $dates === [] ? 'No session chosen yet' : implode('; ', $dates),
        'People' => $people === [] ? null : count($people).': '.implode(', ', $people),
        'Customer' => $order->contact_name ?? $order->user->name,
        'WhatsApp' => $order->contactWhatsApp(),
        'Email' => $order->user->email,
        'Paid' => match (true) {
            $balance !== null => Money::format($balance->amount_minor, $balance->currency).' balance, by card',
            $covered => 'Covered by gift voucher or account credit',
            $order->takesDeposit() => Money::format($order->amount_minor, $order->currency).' deposit, by card',
            default => Money::format($order->amount_minor, $order->currency).', by card',
        },
        'Still to pay' => $balance === null && $event?->hasBalanceDue() ? Money::format($event->balanceMinor(), $order->currency) : null,
    ], fn ($value) => filled($value));

    // Table cells: customer text stays plain (no Markdown, pipes or line breaks).
    $plain = fn (string $value): string => preg_replace('/([\\\\`*_{}\[\]()#+\-.!|<>~])/', '\\\\$1', $value) ?? '';
    $cell = fn (string $value): string => e($plain(str_replace(['|', "\r", "\n"], ['/', ' ', ' '], $value)));
@endphp
<x-mail::message>
# {{ $balance !== null ? 'Balance paid' : 'New paid booking' }}

{{ $balance !== null ? 'A customer paid the rest of their event booking online.' : 'A new booking is paid and confirmed. The customer has their confirmation email; there is nothing to approve.' }}

<x-mail::table>
| | |
|:--|:--|
{!! collect($rows)->map(fn ($value, $label) => '| '.$label.' | '.$cell((string) $value).' |')->implode("\n") !!}
</x-mail::table>

<x-mail::button :url="$orderUrl">
Open the order
</x-mail::button>

Ride Pakistan
</x-mail::message>
