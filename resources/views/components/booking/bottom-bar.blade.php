{{--
    Fixed bottom booking bar for phones and tablets (below lg). The page gets
    matching bottom padding automatically (see .bottom-bar in app.css).

    <x-booking.bottom-bar :from-minor="1000000" book-href="#book" />
--}}
@props([
    'fromMinor',
    'wasMinor' => null,
    'promotionLabel' => null,
    'bookHref',
    'unit' => 'per rider',
    'variant' => 'primary',
    'label' => 'Book now',
])

<aside aria-label="Price and booking" {{ $attributes->class('bottom-bar fixed inset-x-0 bottom-0 z-30 border-t border-line bg-earth/95 pt-3 backdrop-blur-md lg:hidden') }}>
    <div class="wrap flex items-center justify-between gap-4">
        <p class="flex max-w-3/5 flex-col leading-tight min-[375px]:shrink-0">
            @if ($wasMinor !== null)
                <span class="text-xs font-semibold text-gold">{{ $promotionLabel }}</span>
            @else
                <span class="text-xs text-sand-dim">From</span>
            @endif
            <span class="flex flex-wrap items-baseline gap-x-2">
                <x-money :minor="$fromMinor" class="font-display text-display-xs font-black" />
                <x-was-price :minor="$wasMinor" class="text-xs text-sand-dim" />
            </span>
            @if ($unit)<span class="text-xs text-sand-dim">{{ $unit }}</span>@endif
        </p>
        <x-button :href="$bookHref" :variant="$variant">{{ $label }}</x-button>
    </div>
</aside>
