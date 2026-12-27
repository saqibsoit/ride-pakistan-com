<?php

declare(strict_types=1);

namespace App\Filament\Resources\RideEvents\Schemas;

use App\Enums\BalanceDue;
use App\Enums\EventPaymentMode;
use App\Enums\EventQuestionScope;
use App\Enums\EventQuestionType;
use App\Filament\Support\ContentFields;
use App\Support\Events\EventPageTexts;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

/**
 * The event builder form (decided 2026-11-22). Prices (tiers) and dates
 * (occurrences) are managed in the tables below it, once the event is saved.
 */
class RideEventForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Event')
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make('Basics')
                            ->columns(2)
                            ->schema([
                                TextInput::make('title')->required()->maxLength(120)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (?string $state, Set $set, Get $get) => $get('slug') === null || $get('slug') === '' ? $set('slug', Str::slug((string) $state)) : null),
                                TextInput::make('slug')->required()->maxLength(120)->alphaDash()->unique(ignoreRecord: true)
                                    ->helperText('The page address: /events/{slug}. Changing it breaks links already shared (Instagram bio, stories).'),
                                Select::make('ride_event_category_id')->label('Category')
                                    ->relationship('category', 'name', fn ($query) => $query->where('is_active', true)->orderBy('sort')->orderBy('name'))
                                    ->createOptionForm([
                                        TextInput::make('name')->required()->maxLength(60),
                                        TextInput::make('slug')->required()->maxLength(60)->alphaDash()->unique('ride_event_categories', 'slug'),
                                    ])
                                    ->helperText('The filter chips on /events. Manage the list under Content → Event categories.'),
                                TextInput::make('location_name')->label('Location')->maxLength(120)->placeholder('Yashwala Ranch, Islamabad')
                                    ->helperText('Shown in the key facts, emails and search results. Leave empty to use the venue.'),
                                TextInput::make('hero_eyebrow')->label('Hero: small line above the title')->maxLength(60)->placeholder('Horsemanship Day'),
                                TextInput::make('hero_heading')->label('Hero: big title')->maxLength(60)->placeholder('Ranch & Trail')
                                    ->helperText('Leave empty to use the event title.'),
                                TextInput::make('hero_intro')->label('Hero: one sentence')->maxLength(250)->columnSpanFull()
                                    ->helperText('Under the big title, over the cover photo. Leave empty to use the short description.'),
                                Textarea::make('summary')->label('Short description')->rows(2)->maxLength(300)->columnSpanFull()
                                    ->helperText('One or two sentences: what, where, when, for whom. Shown on cards, and in the hero when it has no sentence of its own. The text under "The details" is in the Page texts tab.'),
                                MarkdownEditor::make('description')->label('Long description')->columnSpanFull()
                                    ->toolbarButtons([['bold', 'italic', 'link'], ['heading'], ['bulletList', 'orderedList'], ['undo', 'redo']]),
                                Toggle::make('is_featured')->label('Featured')->helperText('Shown first, with a "Featured" tag.'),
                                Toggle::make('show_group_size')->label('Show riders per day')->helperText('Adds "Only 7 riders per day" to the page, using the places set on the dates.'),
                            ]),
                        Tab::make('Payment and booking rules')
                            ->columns(2)
                            ->schema([
                                Select::make('payment_mode')->label('Payment')->options(EventPaymentMode::class)->required()->default(EventPaymentMode::Full->value)->live(),
                                TextInput::make('deposit_percent')->label('Deposit (%)')->integer()->minValue(1)->maxValue(100)->suffix('%')
                                    ->visible(fn (Get $get): bool => self::isDeposit($get('payment_mode')))
                                    ->required(fn (Get $get): bool => self::isDeposit($get('payment_mode')))
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(fn (mixed $state, Set $set) => is_numeric($state) ? $set('non_refundable_percent', (int) $state) : null)
                                    ->helperText('1 to 100. Charged at booking; it confirms the place. Deposits are non-refundable. 100 % is saved as "Full payment at booking": one charge, no balance.'),
                                TextInput::make('non_refundable_percent')->label('Non-refundable share (%)')->integer()->minValue(0)->maxValue(100)->suffix('%')->required()->default(0)
                                    ->helperText('Kept when a customer cancels before the cutoff (usually the deposit). 0 = full refund before the cutoff. After the cutoff nothing is refunded; if we cancel, everything is.'),
                                TextInput::make('cancellation_cutoff_days')->label('Cancellation cutoff (days before)')->integer()->minValue(0)->maxValue(365)->required()->default(7),
                                Select::make('balance_due')->label('Balance due')->options(BalanceDue::class)->default(BalanceDue::OnTheDay->value)->live()
                                    ->visible(fn (Get $get): bool => self::isDeposit($get('payment_mode'))),
                                TextInput::make('balance_deadline_hours')->label('Online deadline (hours before the start)')->integer()->minValue(0)->maxValue(2000)->default(0)
                                    ->visible(fn (Get $get): bool => self::isDeposit($get('payment_mode')) && ($get('balance_due') === BalanceDue::ByDeadline->value || $get('balance_due') === BalanceDue::ByDeadline)),
                                TextInput::make('min_per_booking')->label('Fewest people per booking')->integer()->minValue(1)->maxValue(50)->required()->default(1),
                                TextInput::make('max_per_booking')->label('Most people per booking')->integer()->minValue(1)->maxValue(50)->placeholder('20')
                                    ->helperText('Never more than the seats left on a date.'),
                                DateTimePicker::make('booking_opens_at')->label('Bookings open (Pakistan time)')->seconds(false)->timezone((string) config('app.display_timezone'))
                                    ->helperText('Leave empty to open as soon as it is published.'),
                                TextInput::make('booking_closes_hours')->label('Bookings close (hours before the start)')->integer()->minValue(0)->maxValue(2000)->required()->default(24),
                                Toggle::make('waitlist_enabled')->label('Waitlist when full')->helperText('Signed-in customers can join a full date and get an offer when places free up.'),
                                TextInput::make('acknowledgement_text')->label('Required checkbox at booking')->maxLength(300)->columnSpanFull()
                                    ->placeholder('I’ll wear a cowboy hat and western wear, and bring my own riding helmet.')
                                    ->helperText('Optional. When set, customers must tick it to book; it is repeated in their emails.'),
                            ]),
                        Tab::make('Promotion')
                            ->icon('heroicon-o-receipt-percent')
                            ->columns(2)
                            ->schema([
                                DateTimePicker::make('promotion_starts_at')->label('Promotion starts (Pakistan time)')->seconds(false)->timezone((string) config('app.display_timezone'))
                                    ->helperText('Leave empty to start straight away.'),
                                DateTimePicker::make('promotion_ends_at')->label('Promotion ends (Pakistan time)')->seconds(false)->timezone((string) config('app.display_timezone'))
                                    ->after('promotion_starts_at')
                                    ->helperText('The normal price comes back by itself. Leave empty to run until you remove the promotion price.'),
                                TextInput::make('page_texts.promotion_label')->label('Label')->maxLength(40)->placeholder('Promotion price')->columnSpanFull()
                                    ->helperText('Shown over the price while the promotion runs, with the last day when there is an end. The promotion price itself is under "Prices", below this form. Bookings already made keep their price.'),
                            ]),
                        Tab::make('Content')
                            ->schema([self::blocks()]),
                        Tab::make('Page texts')
                            ->schema(self::pageTexts()),
                        Tab::make('Questions')
                            ->schema([
                                Repeater::make('questions')
                                    ->label('Custom questions')
                                    ->helperText('Asked at booking, for each person or once per booking. Answers are on the run sheet and in the export.')
                                    ->schema([
                                        Hidden::make('key')->default(fn (): string => (string) Str::uuid()),
                                        TextInput::make('label')->label('Question')->required()->maxLength(150),
                                        Select::make('type')->options(EventQuestionType::class)->required()->default(EventQuestionType::Text->value)->live(),
                                        TagsInput::make('options')->label('Choices')
                                            ->visible(fn (Get $get): bool => $get('type') === EventQuestionType::Select->value || $get('type') === EventQuestionType::Select)
                                            ->required(fn (Get $get): bool => $get('type') === EventQuestionType::Select->value || $get('type') === EventQuestionType::Select),
                                        Select::make('scope')->label('Ask')->options(EventQuestionScope::class)->required()->default(EventQuestionScope::Attendee->value),
                                        Toggle::make('required'),
                                    ])
                                    ->columns(2)
                                    ->reorderable()
                                    ->collapsible()
                                    ->itemLabel(fn (array $state): ?string => is_string($state['label'] ?? null) ? $state['label'] : null)
                                    ->defaultItems(0)
                                    ->maxItems(15),
                            ]),
                        Tab::make('Media and SEO')
                            ->columns(2)
                            ->schema([
                                ContentFields::image('cover_image', 'Cover image'),
                                TextInput::make('cover_image_alt')->label('Cover alt text')->maxLength(200)
                                    ->helperText('Describe the photo for people who cannot see it.'),
                                Repeater::make('gallery')
                                    ->label('Gallery')
                                    ->schema([
                                        ContentFields::image('image', 'Photo')->required(),
                                        TextInput::make('alt')->label('Alt text')->required()->maxLength(200),
                                    ])
                                    ->columns(2)
                                    ->maxItems(12)
                                    ->reorderable()
                                    ->defaultItems(0)
                                    ->columnSpanFull(),
                                TextInput::make('video_url')->label('Video link')->url()->maxLength(255)
                                    ->rule('regex:/^https:\/\//')
                                    ->helperText('An https:// link (Instagram reel, YouTube). Shown as a "Video" button.'),
                                TextInput::make('meta_title')->maxLength(60),
                                Textarea::make('meta_description')->rows(2)->maxLength(160)->columnSpanFull(),
                            ]),
                    ]),
            ]);
    }

    /**
     * The page's headings, labels, buttons and lines (EventPageTexts). The
     * placeholder is what the page shows while a field is empty.
     *
     * @return list<Section>
     */
    private static function pageTexts(): array
    {
        $input = fn (string $key, string $label, int $max, ?string $placeholder = null): TextInput => TextInput::make('page_texts.'.$key)
            ->label($label)->maxLength($max)->placeholder($placeholder ?? EventPageTexts::DEFAULTS[$key]);

        return [
            Section::make('Lines')
                ->description('Leave a date line empty and it follows the dates by itself. Text you type here stays the same when the dates change.')
                ->columns(2)
                ->schema([
                    Textarea::make('page_texts.details_intro')->label('Text under "The details"')->rows(3)->maxLength(600)->columnSpanFull()
                        ->helperText('Leave empty to show no text there.'),
                    $input('price_unit', 'After the price', 40)
                        ->helperText('For example "per person, per day" when each date is its own one-day event.'),
                    $input('price_note', 'Note about the price', 200, 'Each date is a separate one-day event.')
                        ->helperText('Shown with the price, above the dates and on the booking page. Leave empty to show nothing.'),
                    $input('hero_line', 'Hero: dates line', 150, 'From the dates'),
                    $input('when_text', 'When', 150, 'From the dates'),
                    $input('group_size_text', 'Group size', 100, 'From the places on the dates')
                        ->helperText('Shown when "Show riders per day" is on.'),
                    $input('closing_heading', 'Bottom of the page: heading', 60, 'Same as the hero title'),
                    $input('closing_line', 'Bottom of the page: line', 150, 'Same as the hero dates line'),
                    $input('closing_questions', 'Bottom of the page: before the contact links', 60),
                ]),
            Section::make('Headings')
                ->description('Leave empty to use the grey text. Headings of the story sections, programme and FAQ are in the Content tab.')
                ->columns(2)->collapsible()
                ->schema([
                    $input('details_heading', 'Details', 60),
                    $input('dates_heading', 'Dates', 60),
                    $input('terms_heading', 'Payment and cancellations', 60),
                    $input('map_heading', 'Map', 60),
                    $input('description_heading', 'Long description', 60),
                    $input('gallery_heading', 'Gallery', 60),
                    $input('more_heading', 'Other events', 60),
                ]),
            Section::make('Labels under "The details"')
                ->columns(3)->collapsible()
                ->schema([
                    $input('where_label', 'Where', 40),
                    $input('when_label', 'When', 40),
                    $input('price_label', 'Price', 40),
                    $input('group_size_label', 'Group size', 40),
                    $input('included_label', 'Included', 40),
                    $input('not_included_label', 'Not included', 40),
                    $input('wear_label', 'What to wear', 40),
                    $input('bring_label', 'What to bring', 40),
                    $input('level_label', 'Level', 40),
                    $input('age_label', 'Age', 40),
                    $input('fitness_label', 'Fitness', 40),
                    $input('location_label', 'Getting there', 40),
                ]),
            Section::make('Buttons and links')
                ->columns(3)->collapsible()
                ->schema([
                    $input('reserve_button', 'Main booking button', 24),
                    $input('book_date_button', 'Button on each date', 24),
                    $input('see_dates_button', 'Button when booking is closed', 24),
                    $input('video_button', 'Video button', 24),
                    $input('map_link', 'Link to the map', 40),
                    $input('dates_link', 'Link to the dates', 40),
                ]),
        ];
    }

    /** Optional, sortable content blocks; the format RideEvent::$blocks documents. */
    private static function blocks(): Builder
    {
        $list = fn (string $name, string $label): Repeater => ContentFields::list($name, $label);

        $heading = fn (string $default): TextInput => TextInput::make('heading')->maxLength(100)->placeholder($default)
            ->helperText('Leave empty to use this heading.');
        $text = fn (string $label): MarkdownEditor => MarkdownEditor::make('text')->label($label)
            ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList'], ['undo', 'redo']]);

        return Builder::make('blocks')
            ->label('Sections')
            ->helperText('Shown in this order. What’s included, what to bring, what to wear, requirements and the location note are gathered under "The details", then the FAQ. Empty sections are hidden.')
            ->blocks([
                Block::make('about')->label('What is this?')->icon('heroicon-o-book-open')
                    ->schema([$heading('What is this?'), $text('Text')]),
                Block::make('ride')->label('What will you ride?')->icon('heroicon-o-heart')
                    ->schema([$heading('What will you ride?'), $text('Text')]),
                Block::make('flow')->label('How the day flows (parts with photos)')->icon('heroicon-o-map')
                    ->schema([
                        $heading('How the morning flows'),
                        Repeater::make('parts')
                            ->schema([
                                TextInput::make('label')->maxLength(40)->placeholder('Part one'),
                                TextInput::make('title')->required()->maxLength(80)->placeholder('The Ranch'),
                                ContentFields::image('image', 'Photo'),
                                TextInput::make('alt')->label('Alt text')->maxLength(200)->requiredWith('image')
                                    ->helperText('Describe the photo for people who cannot see it.'),
                                Repeater::make('items')->label('Steps')
                                    ->schema([
                                        TextInput::make('title')->required()->maxLength(80),
                                        Textarea::make('text')->required()->rows(2)->maxLength(400),
                                    ])
                                    ->reorderable()->defaultItems(1)->columnSpanFull(),
                            ])
                            ->columns(2)->reorderable()->collapsible()->defaultItems(1)->maxItems(6)
                            ->itemLabel(fn (array $state): ?string => is_string($state['title'] ?? null) ? $state['title'] : null),
                    ]),
                Block::make('takeaways')->label('What you’ll walk away with')->icon('heroicon-o-trophy')
                    ->schema([$heading('What you’ll walk away with'), $list('items', 'Points')]),
                Block::make('audience')->label('Who it’s for')->icon('heroicon-o-user-group')
                    ->schema([$heading('Who it’s for'), $text('Text')]),
                Block::make('programme')->label('Programme (timeline)')->icon('heroicon-o-clock')
                    ->schema([
                        $heading('The programme'),
                        Repeater::make('items')->label('Steps')
                            ->schema([
                                TextInput::make('time')->required()->maxLength(20)->placeholder('10:00'),
                                TextInput::make('activity')->required()->maxLength(150),
                            ])
                            ->columns(2)->reorderable()->defaultItems(1),
                    ]),
                Block::make('included')->label('What’s included / not included')->icon('heroicon-o-check-circle')
                    ->schema([$list('included', 'Included'), $list('not_included', 'Not included')]),
                Block::make('bring')->label('What to bring')->icon('heroicon-o-shopping-bag')
                    ->schema([$list('items', 'Items')]),
                Block::make('dress_code')->label('What to wear (dress code)')->icon('heroicon-o-sparkles')
                    ->schema([
                        TextInput::make('text')->label('In one line')->maxLength(200)->placeholder('No hat, no ride.'),
                        $list('items', 'Details'),
                    ]),
                Block::make('requirements')->label('Requirements')->icon('heroicon-o-shield-check')
                    ->schema([
                        TextInput::make('level')->label('Riding level')->maxLength(150),
                        TextInput::make('age')->label('Age')->maxLength(150),
                        TextInput::make('fitness')->label('Fitness')->maxLength(150),
                    ])->columns(3),
                Block::make('faq')->label('FAQ')->icon('heroicon-o-question-mark-circle')
                    ->schema([
                        $heading('Questions'),
                        Repeater::make('items')->label('Questions')
                            ->schema([
                                TextInput::make('question')->required()->maxLength(200),
                                Textarea::make('answer')->required()->rows(3)->maxLength(1000),
                            ])
                            ->reorderable()->defaultItems(1),
                    ]),
                Block::make('location')->label('Location note')->icon('heroicon-o-map-pin')
                    ->schema([Textarea::make('text')->required()->rows(3)->maxLength(600)]),
                Block::make('photos')->label('Photos')->icon('heroicon-o-photo')
                    ->schema([
                        TextInput::make('heading')->maxLength(100),
                        Repeater::make('images')
                            ->schema([
                                ContentFields::image('image', 'Photo')->required(),
                                TextInput::make('alt')->label('Alt text')->required()->maxLength(200),
                            ])
                            ->columns(2)->reorderable()->maxItems(12)->defaultItems(1),
                    ]),
            ])
            ->blockNumbers(false)
            ->collapsible()
            ->reorderable()
            ->columnSpanFull();
    }

    private static function isDeposit(mixed $mode): bool
    {
        return $mode === EventPaymentMode::Deposit || $mode === EventPaymentMode::Deposit->value;
    }
}
