{{--
    Full-height photo hero. The headline uses --text-hero, which scales with
    viewport width AND height so it never collides with the header.

    <x-hero image="hero.jpg" image-alt="..." :lines="['Never touched', 'a horse?', 'Perfect.']" lede="...">
        <x-button href="/prices">See sessions and prices</x-button>
    </x-hero>

    Use with <x-layouts.app overlay-header>. Default slot = calls to action.
    Optional slots: eyebrow (above the headline), meta (a line under the lede).
--}}
@props([
    'image',
    'imageAlt',
    'lines' => [],
    'lede' => null,
    'focus' => 'focus',
])

@php
    $positions = [
        'focus' => 'hero-image-focus',
        'center' => 'object-center',
        'top' => 'object-top',
        'event' => 'event-cover-focus',
    ];
    $preload = \App\Support\ResponsiveImage::for($image);
@endphp

{{-- The hero photo is the LCP element: start fetching it with the CSS (milestone 11). --}}
@push('head')
    @forelse ($preload->sources as $type => $srcset)
        @if ($loop->first)
            <link rel="preload" as="image" type="{{ $type }}" imagesrcset="{{ $srcset }}" imagesizes="100vw" fetchpriority="high">
        @endif
    @empty
        {{-- No variants generated yet (e.g. a fresh checkout): the original file. --}}
        <link rel="preload" as="image" href="{{ $preload->src }}" fetchpriority="high">
    @endforelse
@endpush

<section {{ $attributes->class('hero-scrim relative flex min-h-svh items-end overflow-hidden') }}>
    <x-img
        :src="$image"
        :alt="$imageAlt"
        sizes="100vw"
        priority
        class="absolute inset-0 size-full object-cover motion-safe:animate-settle {{ $positions[$focus] ?? $positions['focus'] }}"
    />
    <div class="wrap hero-content relative z-10">
        @isset($eyebrow)
            <p class="mb-4 text-sm font-semibold uppercase tracking-label text-gold">{{ $eyebrow }}</p>
        @endisset
        {{-- Explicit lines set their own breaks; free text is capped at 10ch. --}}
        <h1 @class(['text-hero', 'max-w-headline' => $lines === []])>
            @foreach ($lines as $line)
                <span class="block">{{ $line }}</span>
            @endforeach
            {{ $title ?? '' }}
        </h1>
        @if ($lede)
            <p class="mt-7 max-w-prose text-lede text-sand">{{ $lede }}</p>
        @endif
        @isset($meta)
            <p class="mt-6 max-w-prose border-t border-line pt-5 text-sm text-sand">{{ $meta }}</p>
        @endisset
        @if (trim((string) $slot) !== '')
            <div class="mt-9 flex flex-wrap gap-3.5">{{ $slot }}</div>
        @endif
    </div>
</section>
