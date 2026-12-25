<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Enums\EventPaymentMode;
use App\Models\RideEvent;

/**
 * Writes the "Ranch & Trail" copy into the Horsemanship Day event (decided
 * 2026-12-25), once, from a migration. Everything here is ordinary event
 * content that admins edit afterwards under Content → Events. Prices,
 * dates, cancellation rules and orders are not touched. The "Dietary needs"
 * question goes (no lunch any more); answers on old orders stay.
 *
 * The event's own gallery photos become the Ranch and Trail pictures.
 */
final class UpdateHorsemanshipDay
{
    public const SLUG = 'horsemanship';

    public const VENUE = 'Yashwala Ranch by Ride Pakistan, Islamabad';

    public function handle(): ?RideEvent
    {
        $event = RideEvent::query()->where('slug', self::SLUG)->first();

        if ($event === null) {
            return null;
        }

        $photos = array_values(array_filter($event->gallery ?? [], fn (array $photo): bool => $photo['image'] !== ''));

        $event->fill([
            'title' => 'Horsemanship Day',
            'hero_eyebrow' => 'Horsemanship Day',
            'hero_heading' => 'Ranch & Trail',
            'hero_intro' => 'A morning with horses at Yashwala Ranch by Ride Pakistan, ending with an hour on the Alexander Trail in the Margalla Hills.',
            'show_group_size' => true,
            'summary' => 'A morning with horses at Yashwala Ranch by Ride Pakistan: horsemanship on the ground, an arena lesson and a guided ride of about an hour on the Alexander Trail in the Margalla Hills. Open to all.',
            'description' => null,
            'location_name' => self::VENUE,
            'cover_image_alt' => 'A rider in a white cowboy hat stroking a horse’s face while another horse grazes beside them',
            'gallery' => count($photos) > 2 ? array_slice($photos, 2) : null,
            'blocks' => self::blocks($photos[0]['image'] ?? null, $photos[1]['image'] ?? null),
            // 100 % advance: the whole price at booking, no balance.
            'payment_mode' => EventPaymentMode::Full,
            'acknowledgement_text' => null,
            'questions' => array_values(array_filter(
                $event->questions ?? [],
                fn (array $question): bool => ! str_contains(mb_strtolower((string) ($question['label'] ?? '')), 'dietary'),
            )),
            'meta_title' => 'Ranch & Trail: Horsemanship and the Alexander Trail',
            'meta_description' => 'Ranch & Trail in Islamabad: horsemanship, an arena lesson and an hour’s ride on the Alexander Trail. Weekends, 2 to 31 January 2027.',
        ])->save();

        return $event;
    }

    /**
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    private static function blocks(?string $ranchPhoto, ?string $trailPhoto): array
    {
        return [
            ['type' => 'about', 'data' => [
                'heading' => null,
                'text' => "Most people get on a horse without ever really meeting it. Horsemanship Day is different. You spend the first part of the morning on the ground, learning how horses think, how to approach them, and how to prepare one for a ride. Then you put it into practice in the arena, and finish with a guided ride out onto the Alexander Trail.\n\nIt’s a calm, small-group experience, built for people who want to understand horses, not just sit on one.",
            ]],
            ['type' => 'ride', 'data' => [
                'heading' => null,
                'text' => 'You’ll ride one of our calm, trained ranch horses, matched to your height, weight and confidence level by our trainer. You don’t need your own horse or any equipment except a helmet. Every rider is guided throughout, in the arena and on the trail.',
            ]],
            ['type' => 'flow', 'data' => [
                'heading' => null,
                'parts' => [
                    ['label' => 'Part one', 'title' => 'The Ranch', 'image' => $ranchPhoto, 'alt' => 'A person standing with two horses among the trees', 'items' => [
                        ['title' => 'Meet the herd', 'text' => 'Arrive, settle in and get introduced to the horses.'],
                        ['title' => 'Horsemanship', 'text' => 'Grooming, tacking and saddling, and how to lead and handle a horse safely.'],
                        ['title' => 'Arena lesson', 'text' => 'Your first ride, or a refresher, with our trainer. How to sit, steer, stop and stay relaxed in the saddle.'],
                    ]],
                    ['label' => 'Part two', 'title' => 'The Trail', 'image' => $trailPhoto, 'alt' => 'A rider in a cowboy hat on a chestnut horse, with a group of riders behind', 'items' => [
                        ['title' => 'The outride', 'text' => 'About an hour on the Alexander Trail through the Margalla Hills, riding as a small group with our guides.'],
                    ]],
                ],
            ]],
            ['type' => 'takeaways', 'data' => ['heading' => null, 'items' => [
                'How to read a horse’s body language and approach one with confidence',
                'How to groom, tack up and lead a horse yourself',
                'The basics of riding: balance, steering and stopping',
                'Your first real trail ride, and a morning you’ll want to repeat',
            ]]],
            ['type' => 'audience', 'data' => [
                'heading' => null,
                'text' => 'Open to all, whether you’ve never touched a horse or ride now and then. Great for friends, couples and anyone looking for a different kind of weekend in Islamabad.',
            ]],
            ['type' => 'included', 'data' => [
                'included' => ['Horsemanship session', 'Arena lesson', 'Guided outride (about 1 hour)'],
                'not_included' => ['Transport to the ranch', 'Riding helmet (please bring your own)'],
            ]],
            ['type' => 'dress_code', 'data' => ['text' => null, 'items' => [
                'Comfortable clothes and closed shoes or boots',
                'Cowboy hats and western wear are welcome',
            ]]],
            ['type' => 'bring', 'data' => ['items' => ['Riding helmet', 'Water bottle', 'Sun cream']]],
            ['type' => 'faq', 'data' => ['items' => [
                ['question' => 'I’ve never ridden before. Can I join?', 'answer' => 'Yes. The morning is designed to start from zero, and our trainer guides you at every step.'],
                ['question' => 'Do I choose my horse?', 'answer' => 'Our trainer matches you with a horse that suits your size and comfort level.'],
                ['question' => 'How long is the trail ride?', 'answer' => 'About an hour, on the Alexander Trail in the Margalla Hills.'],
                ['question' => 'Can I come alone?', 'answer' => 'Absolutely. Many riders join solo, and groups are small and friendly.'],
                ['question' => 'What if it rains?', 'answer' => 'If we cancel for weather, you can move to another date or get a full refund.'],
            ]]],
        ];
    }
}
