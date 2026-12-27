<?php

declare(strict_types=1);

use App\Support\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * A riding helmet is optional, but recommended (decided 2026-12-27; it was
 * compulsory). Updates the published terms and refund policy, the refund
 * policy setting, the helmet notice (session pages, FAQ, emails) and
 * Horsemanship Day. Only the known sentences change: a text an admin
 * rewrote stays, with a warning in the log for the legal ones.
 */
return new class extends Migration
{
    private const DATE = 'Last updated: 27 December 2026';

    private const TERMS_OLD = '- Bring your own properly fitted riding helmet and wear it whenever you are mounted. Wear closed shoes and long trousers.';

    private const TERMS_NEW = '- A riding helmet is optional, but we recommend wearing a properly fitted one whenever you are mounted. Please bring your own. Wear closed shoes and long trousers.';

    private const REFUND_OLD = '- **No helmet:** riders must bring their own riding helmet. A rider without one can\'t ride, and this counts as a no-show.';

    private const REFUND_NEW = '- **Helmets:** a riding helmet is optional, but we recommend wearing one. Please bring your own.';

    private const NOTICE_OLD = 'Please bring your own riding helmet. Riders without a helmet can’t ride.';

    private const NOTICE_NEW = 'A riding helmet is optional, but we recommend wearing one. Please bring your own.';

    private const EVENT = [
        'any equipment except a helmet (optional).' => 'any equipment. A riding helmet is optional, but we recommend wearing one.',
        'any equipment. A riding helmet is optional.' => 'any equipment. A riding helmet is optional, but we recommend wearing one.',
        'Riding helmet (optional & please bring your own)' => 'Riding helmet (optional but recommended, please bring your own)',
        'Riding helmet (optional, please bring your own)' => 'Riding helmet (optional but recommended, please bring your own)',
        'Riding helmet (optional)' => 'Riding helmet (optional but recommended)',
    ];

    public function up(): void
    {
        $this->page('terms', self::TERMS_OLD, self::TERMS_NEW);
        $this->page('refund-policy', self::REFUND_OLD, self::REFUND_NEW);

        $this->setting('policies.refund', fn (string $text): string => str_contains($text, self::REFUND_OLD)
            ? $this->dated(str_replace(self::REFUND_OLD, self::REFUND_NEW, $text))
            : $text);
        // Empty hid the notice; the owner wants the recommendation shown.
        $this->setting('policies.helmet_notice', fn (string $text): string => in_array(trim($text), ['', self::NOTICE_OLD], true) ? self::NOTICE_NEW : $text);
        // Written straight to the table: without this /prices keeps the old policy.
        app(Settings::class)->flush();

        $event = DB::table('ride_events')->where('slug', 'horsemanship')->first(['id', 'blocks']);
        $blocks = $event === null ? null : json_decode((string) $event->blocks, true);

        if ($event !== null && is_array($blocks)) {
            array_walk_recursive($blocks, function (mixed &$value): void {
                $value = is_string($value) ? strtr($value, self::EVENT) : $value;
            });

            DB::table('ride_events')->where('id', $event->id)->update(['blocks' => $this->json($blocks)]);
        }
    }

    public function down(): void
    {
        // Content and policy: edited in the admin from here on.
    }

    private function page(string $slug, string $old, string $new): void
    {
        $row = DB::table('pages')->where('slug', $slug)->first(['id', 'body']);
        $body = $row === null ? null : json_decode((string) $row->body, true);

        if ($row === null || ! is_array($body)) {
            return; // not seeded yet: PageSeeder brings the current text
        }

        $texts = array_map(fn (mixed $block): string => is_array($block) ? (string) ($block['data']['content'] ?? '') : '', $body);
        $all = implode("\n", $texts);

        if (str_contains($all, $new)) {
            return;
        }

        if (substr_count($all, $old) !== 1) {
            Log::warning('Legal page /'.$slug.' was edited since it was published; the helmet wording was not applied. Update it in the admin Pages screen.');

            return;
        }

        foreach ($texts as $i => $text) {
            if ($text !== '') {
                $body[$i]['data']['content'] = $this->dated(str_replace($old, $new, $text));
            }
        }

        DB::table('pages')->where('id', $row->id)->update(['body' => $this->json($body), 'updated_at' => now()]);
    }

    /** @param  Closure(string): string  $change */
    private function setting(string $key, Closure $change): void
    {
        $row = DB::table('settings')->where('key', $key)->first(['value']);

        if ($row === null) {
            return; // the default in config/settings.php applies
        }

        $current = json_decode((string) $row->value, true);

        if (is_string($current) || $current === null) {
            DB::table('settings')->where('key', $key)->update(['value' => $this->json($change((string) $current)), 'updated_at' => now()]);
        }
    }

    private function dated(string $text): string
    {
        return (string) preg_replace('/^Last updated: \d{1,2} [A-Z][a-z]+ \d{4}/m', self::DATE, $text);
    }

    private function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
};
