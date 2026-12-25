{{--
    One event section (RideEvent::$blocks), shown only when it has content.
    Included, bring, dress_code, requirements and location are rows of "The
    details" in show.blade.php.
--}}
@php
    $type = $block['type'] ?? null;
    $data = is_array($block['data'] ?? null) ? $block['data'] : [];
    $strings = fn (mixed $list): array => array_values(array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : '', (array) $list)));
    $rows = fn (mixed $list, string ...$keys): array => array_values(array_filter((array) $list, fn ($row) => is_array($row) && collect($keys)->every(fn (string $key): bool => ! empty($row[$key]))));
    $heading = fn (string $default): string => is_string($data['heading'] ?? null) && trim($data['heading']) !== '' ? trim($data['heading']) : $default;
    $text = is_string($data['text'] ?? null) ? trim($data['text']) : '';
    $id = 'block-'.$i;
    $storyHeadings = ['about' => 'What is this?', 'ride' => 'What will you ride?', 'audience' => 'Who it’s for'];
@endphp

@switch($type)
    @case('about')
    @case('ride')
    @case('audience')
        @if ($text !== '')
            <section class="wrap grid gap-8 md:grid-cols-3 md:gap-16" aria-labelledby="{{ $id }}">
                <h2 id="{{ $id }}" class="gold-rule text-display-lg">{{ $heading($storyHeadings[$type]) }}</h2>
                <div class="prose-content text-lede text-sand-dim md:col-span-2">{!! \App\Support\Markdown::toHtml($text) !!}</div>
            </section>
        @endif
        @break

    @case('flow')
        @php($parts = $rows($data['parts'] ?? [], 'title'))
        @if ($parts !== [])
            <section class="wrap" aria-labelledby="{{ $id }}">
                <h2 id="{{ $id }}" class="gold-rule mb-12 text-display-lg">{{ $heading('How the morning flows') }}</h2>
                <div class="flex flex-col gap-16 md:gap-24">
                    @foreach ($parts as $part)
                        <article class="grid items-center gap-8 md:grid-cols-2 md:gap-16">
                            @if (! empty($part['image']))
                                <x-img :src="$part['image']" :alt="(string) ($part['alt'] ?? '')" sizes="(min-width: 75rem) 36rem, (min-width: 48rem) 50vw, 100vw" @class(['aspect-4/5 w-full object-cover', 'md:order-last' => $loop->even]) />
                            @endif
                            <div>
                                @if (! empty($part['label']))
                                    <p class="font-accent text-display-xs text-gold">{{ $part['label'] }}</p>
                                @endif
                                <h3 class="mt-2 text-display-md">{{ $part['title'] }}</h3>
                                <dl class="mt-8 border-t border-line">
                                    @foreach ($rows($part['items'] ?? [], 'title', 'text') as $item)
                                        <div class="border-b border-line py-5">
                                            <dt class="font-semibold">{{ $item['title'] }}</dt>
                                            <dd class="mt-1 text-sand-dim">{{ $item['text'] }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif
        @break

    @case('takeaways')
        @php($items = $strings($data['items'] ?? []))
        @if ($items !== [])
            <section class="wrap grid gap-8 md:grid-cols-3 md:gap-16" aria-labelledby="{{ $id }}">
                <h2 id="{{ $id }}" class="gold-rule text-display-lg">{{ $heading('What you’ll walk away with') }}</h2>
                <ul class="tick-list md:col-span-2">@foreach ($items as $item)<li>{{ $item }}</li>@endforeach</ul>
            </section>
        @endif
        @break

    @case('programme')
        @php($items = $rows($data['items'] ?? [], 'activity'))
        @if ($items !== [])
            <section class="wrap max-w-narrow" aria-labelledby="{{ $id }}">
                <h2 id="{{ $id }}" class="gold-rule mb-8 text-display-lg">{{ $heading('The programme') }}</h2>
                <x-step-list>
                    @foreach ($items as $step)
                        <x-step :title="(string) ($step['time'] ?? '')">{{ $step['activity'] }}</x-step>
                    @endforeach
                </x-step-list>
            </section>
        @endif
        @break

    @case('faq')
        @php($items = $rows($data['items'] ?? [], 'question', 'answer'))
        @if ($items !== [])
            <section class="wrap max-w-narrow" aria-labelledby="{{ $id }}">
                <h2 id="{{ $id }}" class="gold-rule mb-8 text-display-lg">{{ $heading('Questions') }}</h2>
                @foreach ($items as $q)
                    <x-faq-item :question="$q['question']" group="event-faq">{{ $q['answer'] }}</x-faq-item>
                @endforeach
            </section>
        @endif
        @break

    @case('photos')
        @php($images = $rows($data['images'] ?? [], 'image'))
        @if ($images !== [])
            <section class="wrap" aria-labelledby="{{ $id }}">
                <h2 id="{{ $id }}" class="gold-rule mb-8 text-display-lg">{{ $heading('Photos') }}</h2>
                <ul class="grid grid-cols-2 gap-3 md:grid-cols-3" role="list">
                    @foreach ($images as $photo)
                        <li><x-img :src="$photo['image']" :alt="(string) ($photo['alt'] ?? '')" sizes="(min-width: 48rem) 33vw, 50vw" class="aspect-4/3 w-full object-cover" /></li>
                    @endforeach
                </ul>
            </section>
        @endif
        @break
@endswitch
