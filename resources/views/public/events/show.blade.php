{{--
    /events/{slug}: an event page (decided 2026-11-22; story layout and the
    dark "ranch" theme 2026-12-25). Hero, the admin's story sections in their
    order, then the details, FAQ, dates with booking, and the rules. Every
    section comes from the event's fields and is left out when empty.
--}}
@php
    use App\Enums\SettingKey;
    use App\Http\Controllers\Public\EventController;
    use App\Support\Events\EventSchedule;
    use App\Support\Money;
    use App\Support\WhatsAppLink;
    $bookUrl = EventController::bookUrl($event);
    $deposit = $event->fromDepositMinor();
    $bookable = $availability->bookable();
    $soldOut = $availability->isSoldOut();
    $canBook = ! $soldOut && $bookable->isNotEmpty();
    $schedule = new EventSchedule($availability->dates);
    $venue = $event->location_name ?: $facts->venueWithLocation();
    // Headings, labels, buttons and lines the admin can reword (tab "Page texts").
    $t = fn (string $key): string => $event->pageText($key);
    $heroMeta = $t('hero_line') !== '' ? [$t('hero_line')] : $schedule->heroParts($event->show_group_size);
    $when = $t('when_text') ?: $schedule->sentence();
    $groupSize = $event->show_group_size ? ($t('group_size_text') ?: $schedule->groupSize()) : '';

    // Gathered under "The details"; the FAQ comes after them.
    $detailTypes = ['included', 'bring', 'dress_code', 'requirements', 'location'];
    $strings = fn (string $type, string $key): array => collect($event->blocksOf($type))->flatMap(fn (array $b): array => (array) ($b[$key] ?? []))
        ->filter(fn ($v): bool => is_string($v) && trim($v) !== '')->map(fn (string $v): string => trim($v))->values()->all();
    $lists = array_filter([
        'included_label' => $strings('included', 'included'),
        'not_included_label' => $strings('included', 'not_included'),
        'wear_label' => [...$strings('dress_code', 'text'), ...$strings('dress_code', 'items')],
        'bring_label' => $strings('bring', 'items'),
        'level_label' => $strings('requirements', 'level'),
        'age_label' => $strings('requirements', 'age'),
        'fitness_label' => $strings('requirements', 'fitness'),
        'location_label' => $strings('location', 'text'),
    ]);

    $settings = app(\App\Support\Settings::class);
    $dmUrl = $settings->string(SettingKey::InstagramDmUrl);
    $handle = trim((string) parse_url($settings->string(SettingKey::InstagramUrl), PHP_URL_PATH), '/');
    $whatsAppUrl = app(WhatsAppLink::class)->contact();
    $whatsAppNumber = preg_replace('/^92(\d{3})(\d+)$/', '0$1 $2', (string) preg_replace('/\D+/', '', $settings->string(SettingKey::WhatsAppNumber)));
@endphp

<x-layouts.app :seo="$seo" theme="ranch" overlay-header>
    <x-hero :image="$event->cover_image ?? 'camp.jpg'" :image-alt="(string) $event->cover_image_alt" :lines="[$event->hero_heading ?: $event->title]" :lede="$event->hero_intro ?: $event->summary" focus="event">
        @if ($event->hero_eyebrow ?: $event->category?->name)
            <x-slot:eyebrow>{{ $event->hero_eyebrow ?: $event->category?->name }}</x-slot:eyebrow>
        @endif
        @if ($heroMeta !== [])
            <x-slot:meta>
                @foreach ($heroMeta as $part)<span class="inline-block">{{ $part }}</span>@unless ($loop->last)<span class="px-2 text-gold" aria-hidden="true">·</span><span class="sr-only">, </span>@endunless @endforeach
            </x-slot:meta>
        @endif
        {{-- On phones the fixed booking bar already shows this button. --}}
        <x-button :href="$canBook ? $bookUrl : '#dates'" variant="gold" @class(['max-lg:hidden' => $canBook])>{{ $soldOut ? 'Fully booked: see dates' : ($canBook ? $t('reserve_button') : $t('see_dates_button')) }}</x-button>
        @if ($event->video_url)
            <x-button :href="$event->video_url" variant="ghost" external>{{ $t('video_button') }}</x-button>
        @endif
    </x-hero>

    <div class="wrap pt-8">
        <x-breadcrumb :items="[['label' => 'Home', 'url' => route('home')], ['label' => 'Events', 'url' => route('events.index')], ['label' => $event->title]]" />
    </div>

    <div class="flex flex-col gap-section py-section">
        @if ($event->description)
            <section class="wrap max-w-narrow" aria-labelledby="about-title">
                <h2 id="about-title" class="gold-rule mb-8 text-display-lg">{{ $t('description_heading') }}</h2>
                <div class="prose-content text-sand-dim">{!! \App\Support\Markdown::toHtml($event->description) !!}</div>
            </section>
        @endif

        @foreach ($event->blocks ?? [] as $i => $block)
            @unless (in_array($block['type'] ?? null, [...$detailTypes, 'faq'], true))
                @include('public.events.block', ['block' => $block, 'i' => $i])
            @endunless
        @endforeach

        <section class="wrap" aria-labelledby="facts-title">
            <h2 id="facts-title" class="gold-rule mb-8 text-display-lg">{{ $t('details_heading') }}</h2>
            @if ($t('details_intro') !== '')
                <x-answer class="mb-12">{{ $t('details_intro') }}</x-answer>
            @endif
            <dl class="grid border-t border-line md:grid-cols-2 md:gap-x-16">
                <div class="border-b border-line py-6">
                    <dt class="text-xs font-semibold uppercase tracking-label text-gold">{{ $t('where_label') }}</dt>
                    <dd class="mt-2">{{ $venue }}@if ($facts->mapUrl() !== null)<br><a href="#where-title" class="text-sand-dim underline underline-offset-4">{{ $t('map_link') }}</a>@endif</dd>
                </div>
                <div class="border-b border-line py-6">
                    <dt class="text-xs font-semibold uppercase tracking-label text-gold">{{ $t('when_label') }}</dt>
                    <dd class="mt-2">{{ $schedule->sentence() !== '' ? $when : 'No dates to come.' }}@if ($availability->dates->isNotEmpty())<br><a href="#dates" class="text-sand-dim underline underline-offset-4">{{ $t('dates_link') }}</a>@endif</dd>
                </div>
                <div class="border-b border-line py-6">
                    <dt class="text-xs font-semibold uppercase tracking-label text-gold">{{ $t('price_label') }}</dt>
                    <dd class="mt-2">@if ($event->fromWasPriceMinor() !== null)<span class="font-semibold">{{ $event->promotionLabel() }}</span><br>@endif{{ $event->tiers->count() > 1 ? 'From ' : '' }}<x-was-price :minor="$event->fromWasPriceMinor()" class="text-sand-dim" /> <x-money :minor="$event->fromPriceMinor()" /> {{ $t('price_unit') }}@if ($t('price_note') !== '')<br><span class="text-sand-dim">{{ $t('price_note') }}</span>@endif</dd>
                </div>
                @if ($groupSize !== '')
                    <div class="border-b border-line py-6">
                        <dt class="text-xs font-semibold uppercase tracking-label text-gold">{{ $t('group_size_label') }}</dt>
                        <dd class="mt-2">{{ $groupSize }}</dd>
                    </div>
                @endif
                @foreach ($lists as $label => $items)
                    <div class="border-b border-line py-6">
                        <dt class="text-xs font-semibold uppercase tracking-label text-gold">{{ $t($label) }}</dt>
                        @foreach ($items as $item)
                            <dd class="mt-2">{{ $item }}</dd>
                        @endforeach
                    </div>
                @endforeach
            </dl>
        </section>

        @foreach ($event->blocks ?? [] as $i => $block)
            @if (($block['type'] ?? null) === 'faq')
                @include('public.events.block', ['block' => $block, 'i' => $i])
            @endif
        @endforeach

        <div class="wrap grid items-start gap-12 lg:grid-cols-3 lg:gap-16">
            <div class="flex min-w-0 flex-col gap-16 lg:col-span-2">
                <section aria-labelledby="dates-title" id="dates">
                    <h2 id="dates-title" class="gold-rule mb-8 text-display-lg">{{ $t('dates_heading') }}</h2>
                    @if ($t('price_note') !== '')
                        <p class="mb-6 text-sand-dim">{{ $t('price_note') }}</p>
                    @endif
                    @if ($availability->dates->isEmpty())
                        <p class="text-sand-dim">There are no dates to come. <a href="{{ route('events.index') }}" class="underline underline-offset-4">See other events</a>.</p>
                    @else
                        <ul class="border-t border-line" role="list">
                            @foreach ($availability->dates as $date)
                                @php($open = $bookable->contains('id', $date->id))
                                <li class="flex items-center justify-between gap-4 border-b border-line py-5">
                                    <div class="flex min-w-0 flex-col gap-1">
                                        <p class="font-semibold"><time datetime="{{ $date->starts_at->toIso8601String() }}">{{ $date->dateRangeLabel() }}</time></p>
                                        @if ($open)
                                            <x-seats-left :seats="$date->seatsFree()" :threshold="$availability->threshold" />
                                        @else
                                            <p class="text-sm font-semibold text-sand-dim">{{ $date->status === \App\Enums\SlotStatus::Closed ? 'Not taking bookings' : 'Bookings closed' }}</p>
                                        @endif
                                    </div>
                                    @if ($open && $date->seatsFree() > 0)
                                        <x-button :href="EventController::bookUrl($event, $date->id)" variant="gold" size="sm" class="shrink-0">{{ $t('book_date_button') }}<span class="sr-only">: {{ $date->dateRangeLabel() }}</span></x-button>
                                    @elseif ($open && $event->waitlist_enabled)
                                        <x-button :href="route('account.waitlist.create', $date)" variant="ghost" size="sm">Join the waitlist<span class="sr-only">: {{ $date->dateRangeLabel() }}</span></x-button>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>

                <section aria-labelledby="terms-title">
                    <h2 id="terms-title" class="mb-6 text-display-md">{{ $t('terms_heading') }}</h2>
                    <ul class="tick-list max-w-prose">
                        @if ($event->takesDeposit())
                            <li>Book with a {{ $event->deposit_percent }}% deposit ({{ Money::format((int) $deposit) }} per person at the lowest price), by card or bank transfer. The balance is {{ $event->balance_due === \App\Enums\BalanceDue::OnTheDay ? 'paid on the day, at the venue or online before' : 'paid online before the deadline' }}.</li>
                        @else
                            <li>Pay in full when you book, by card or bank transfer.</li>
                        @endif
                        @foreach ($terms as $line)
                            <li>{{ $line }}</li>
                        @endforeach
                    </ul>
                    @if (\App\Models\Page::query()->where('slug', 'refund-policy')->published()->exists())
                        <p class="mt-4 text-sm text-sand-dim"><a href="{{ route('legal.refund-policy') }}" class="underline underline-offset-4">Our cancellation and refund policy</a></p>
                    @endif
                </section>

                @if ($facts->mapUrl() !== null)
                    <section aria-labelledby="where-title">
                        <x-venue-map :venue="$venue" :heading="$t('map_heading')" />
                    </section>
                @endif
            </div>

            <x-booking.price-box :from-minor="$event->fromPriceMinor()" :was-minor="$event->fromWasPriceMinor()" :promotion-label="$event->promotionLabel()" :unit="$t('price_unit')" variant="gold" :book-href="$canBook ? $bookUrl : '#dates'" :label="$soldOut ? 'Fully booked' : $t('reserve_button')" :note="$event->takesDeposit() ? Money::format((int) $deposit).' deposit to book, non-refundable.' : null">
                @if ($event->takesDeposit())
                    <p class="text-sm font-semibold">{{ Money::format((int) $deposit) }} deposit</p>
                @endif
                <p class="flex items-center gap-2 text-sm text-sand-dim"><x-glyph name="pin" class="size-4" />{{ $venue }}</p>
                @if ($schedule->sentence() !== '')
                    <p class="flex items-center gap-2 text-sm text-sand-dim"><x-glyph name="clock" class="size-4" />{{ $when }}</p>
                @endif
            </x-booking.price-box>
        </div>

        @if (! empty($event->gallery))
            <section class="wrap" aria-labelledby="gallery-title">
                <h2 id="gallery-title" class="gold-rule mb-8 text-display-lg">{{ $t('gallery_heading') }}</h2>
                <ul class="grid grid-cols-2 gap-3 md:grid-cols-3" role="list">
                    @foreach ($event->gallery as $photo)
                        @if (! empty($photo['image']))
                            <li><x-img :src="$photo['image']" :alt="(string) ($photo['alt'] ?? '')" sizes="(min-width: 48rem) 33vw, 50vw" class="aspect-4/3 w-full object-cover" /></li>
                        @endif
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    <section class="border-t border-line bg-earth-2 py-section text-center" aria-labelledby="reserve-title">
        <div class="wrap flex max-w-narrow flex-col items-center gap-6">
            <h2 id="reserve-title" class="text-display-lg">{{ $t('closing_heading') ?: ($event->hero_heading ?: $event->title) }}</h2>
            @if ($t('closing_line') !== '' || $heroMeta !== [])
                <p class="font-accent text-lede text-sand-dim">{{ $t('closing_line') ?: implode(' · ', $heroMeta) }}</p>
            @endif
            <x-button :href="$canBook ? $bookUrl : '#dates'" variant="gold">{{ $canBook ? $t('reserve_button') : $t('see_dates_button') }}</x-button>
            <p class="text-sand-dim">{{ $t('closing_questions') }}
                @if ($dmUrl !== '')<a href="{{ $dmUrl }}" target="_blank" rel="noopener" class="underline underline-offset-4">DM {{ '@'.$handle }}<span class="sr-only"> on Instagram (opens in a new tab)</span></a>@endif
                @if ($whatsAppUrl !== null){{ $dmUrl !== '' ? 'or' : '' }} <a href="{{ $whatsAppUrl }}" target="_blank" rel="noopener" data-track="contact" class="underline underline-offset-4">WhatsApp {{ $whatsAppNumber }}<span class="sr-only"> (opens in a new tab)</span></a>@endif
            </p>
        </div>
    </section>

    @if ($others->isNotEmpty())
        <section class="border-t border-line py-section" aria-labelledby="more-title">
            <div class="wrap">
                <h2 id="more-title" class="mb-10 text-display-lg">{{ $t('more_heading') }}</h2>
                <ul class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($others as $other)
                        <li class="flex">
                            <x-experience-card class="w-full" :title="$other->title" :href="route('events.show', $other)" :book-href="EventController::bookUrl($other)"
                                :image="$other->cover_image ?? 'camp.jpg'" :image-alt="(string) $other->cover_image_alt" :category="$other->category?->name"
                                :description="$other->summary" :price-minor="$other->fromPriceMinor()" :was-minor="$other->fromWasPriceMinor()" :promotion-label="$other->promotionLabel()" :price-unit="$other->pageText('price_unit')" :featured="$other->is_featured" />
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    @if ($canBook)
        <x-booking.bottom-bar :from-minor="$event->fromPriceMinor()" :was-minor="$event->fromWasPriceMinor()" :promotion-label="$event->promotionLabel()" :unit="$t('price_unit')" variant="gold" :book-href="$bookUrl" :label="$t('reserve_button')" />
    @endif
</x-layouts.app>
