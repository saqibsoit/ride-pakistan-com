<?php

declare(strict_types=1);

namespace App\Support\Events;

/**
 * The event page's headings, labels, buttons and lines that admins can
 * reword per event (RideEvent::$page_texts, decided 2026-12-26). An empty
 * text falls back to the default here. Texts with an empty default are
 * either left out of the page (`details_intro`, `price_note`) or worked out from the
 * event's dates and title (the other ones).
 */
final class EventPageTexts
{
    /** @var array<string, string> */
    public const DEFAULTS = [
        // Lines
        'hero_line' => '',
        'when_text' => '',
        'group_size_text' => '',
        'details_intro' => '',
        'price_unit' => 'per person',
        'price_note' => '',
        'promotion_label' => 'Promotion price',
        'closing_line' => '',
        'closing_questions' => 'Questions?',
        // Headings
        'description_heading' => 'About this event',
        'details_heading' => 'The details',
        'dates_heading' => 'Choose your date',
        'terms_heading' => 'Payment and cancellations',
        'map_heading' => 'Where we ride.',
        'gallery_heading' => 'Photos',
        'closing_heading' => '',
        'more_heading' => 'More events',
        // Labels under "The details"
        'where_label' => 'Where',
        'when_label' => 'When',
        'price_label' => 'Price',
        'group_size_label' => 'Group size',
        'included_label' => 'Included',
        'not_included_label' => 'Not included',
        'wear_label' => 'What to wear',
        'bring_label' => 'What to bring',
        'level_label' => 'Level',
        'age_label' => 'Age',
        'fitness_label' => 'Fitness',
        'location_label' => 'Getting there',
        // Buttons and links
        'reserve_button' => 'Reserve your spot',
        'book_date_button' => 'Book this date',
        'see_dates_button' => 'See dates',
        'video_button' => 'Video',
        'map_link' => 'Map and directions',
        'dates_link' => 'See every date',
    ];

    /**
     * Known texts that say something, trimmed; null when none do.
     *
     * @return array<string, string>|null
     */
    public static function clean(mixed $texts): ?array
    {
        $clean = [];

        foreach (array_keys(self::DEFAULTS) as $key) {
            $value = is_array($texts) ? ($texts[$key] ?? null) : null;

            if (is_string($value) && trim($value) !== '') {
                $clean[$key] = trim($value);
            }
        }

        return $clean === [] ? null : $clean;
    }
}
