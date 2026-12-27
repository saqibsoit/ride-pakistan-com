<?php

declare(strict_types=1);

use App\Enums\SettingKey;
use App\Models\Page;
use App\Models\RideEvent;
use App\Support\LegalPages;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/*
| Helmets are optional but recommended (decided 2026-12-27): the migration
| that rewords what was already published. Prefix: `hr`.
*/

const HR_NEW = 'A riding helmet is optional, but we recommend wearing one. Please bring your own.';
const HR_TERMS_OLD = '- Bring your own properly fitted riding helmet and wear it whenever you are mounted. Wear closed shoes and long trousers.';
const HR_REFUND_OLD = '- **No helmet:** riders must bring their own riding helmet. A rider without one can\'t ride, and this counts as a no-show.';

function hrMigrate(): void
{
    (require database_path('migrations/2026_12_27_130000_recommend_helmets_everywhere.php'))->up();
}

function hrPage(string $slug, string $rule): void
{
    Page::query()->updateOrCreate(['slug' => $slug], ['title' => $slug, 'is_published' => true, 'body' => [
        ['type' => 'text', 'data' => ['content' => "Last updated: 1 November 2026\n\nIntro."]],
        ['type' => 'text', 'data' => ['heading' => 'Rules', 'content' => "- One.\n".$rule."\n- Three."]],
    ]]);
}

function hrSetting(string $key, string $value): void
{
    DB::table('settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value), 'created_at' => now(), 'updated_at' => now()]);
}

it('rewords the published pages and settings to match the legal files, once', function (): void {
    hrPage('terms', HR_TERMS_OLD);
    hrPage('refund-policy', HR_REFUND_OLD);
    hrSetting('policies.refund', "Last updated: 1 November 2026\n\n".HR_REFUND_OLD);
    hrSetting('policies.helmet_notice', '');
    hrMigrate();
    hrMigrate();

    foreach (['terms', 'refund-policy'] as $slug) {
        $body = Page::query()->where('slug', $slug)->firstOrFail()->body;
        [, $rule] = explode("\n", $body[1]['data']['content']);

        expect($body[0]['data']['content'])->toBe("Last updated: 27 December 2026\n\nIntro.")
            ->and($body[1]['data']['content'])->toStartWith("- One.\n")->toEndWith("\n- Three.")
            ->and($rule)->toContain('optional, but we recommend')
            ->and(LegalPages::markdown($slug))->toContain($rule);
    }

    $refund = json_decode((string) DB::table('settings')->where('key', 'policies.refund')->value('value'), true);
    expect($refund)->toContain('Last updated: 27 December 2026')->toContain('optional, but we recommend')->not->toContain('no-show')
        ->and(json_decode((string) DB::table('settings')->where('key', 'policies.helmet_notice')->value('value'), true))->toBe(HR_NEW);
});

it('shows the new policy on the prices page at once, even with the settings cached', function (): void {
    hrSetting('policies.refund', "Last updated: 1 November 2026\n\n".HR_REFUND_OLD);
    app(Settings::class)->flush();
    expect(app(Settings::class)->string(SettingKey::RefundPolicy))->toContain('No helmet');

    hrMigrate();
    app()->forgetInstance(Settings::class);

    expect(app(Settings::class)->string(SettingKey::RefundPolicy))->toContain('optional, but we recommend')->not->toContain('No helmet');
    $this->get('/prices')->assertOk()->assertSee('a riding helmet is optional, but we recommend')->assertDontSee('No helmet');
});

it('keeps texts an admin rewrote', function (): void {
    hrPage('terms', '- Our own helmet rule.');
    hrSetting('policies.helmet_notice', 'Ask us about helmets.');
    hrMigrate();

    expect(Page::query()->where('slug', 'terms')->firstOrFail()->body[0]['data']['content'])->toContain('1 November 2026')
        ->and(json_decode((string) DB::table('settings')->where('key', 'policies.helmet_notice')->value('value'), true))->toBe('Ask us about helmets.');
});

it('recommends a helmet on Horsemanship Day, from either wording', function (string $ride, string $item): void {
    $event = RideEvent::factory()->published()->create(['slug' => 'horsemanship', 'blocks' => [
        ['type' => 'ride', 'data' => ['text' => $ride.' Enjoy.']],
        ['type' => 'included', 'data' => ['included' => [], 'not_included' => [$item]]],
        ['type' => 'bring', 'data' => ['items' => ['Riding helmet (optional)', 'Water']]],
    ]]);
    hrMigrate();
    hrMigrate();

    expect($event->refresh()->blocks[0]['data']['text'])->toBe('No need for any equipment. A riding helmet is optional, but we recommend wearing one. Enjoy.')
        ->and($event->blocks[1]['data']['not_included'])->toBe(['Riding helmet (optional but recommended, please bring your own)'])
        ->and($event->blocks[2]['data']['items'])->toBe(['Riding helmet (optional but recommended)', 'Water']);
})->with([
    'live' => ['No need for any equipment except a helmet (optional).', 'Riding helmet (optional & please bring your own)'],
    'staging' => ['No need for any equipment. A riding helmet is optional.', 'Riding helmet (optional, please bring your own)'],
]);

it('no longer says anywhere that a helmet is compulsory', function (): void {
    $this->seed();

    foreach (['/terms', '/refund-policy', '/faq', '/prices', '/sessions/single-session', '/llms.txt'] as $path) {
        $html = (string) $this->get($path)->assertOk()->getContent();
        expect($html)->not->toContain('without a helmet')->not->toContain('No helmet')->not->toContain('must bring their own riding helmet');
    }

    $this->get('/terms')->assertSee('A riding helmet is optional, but we recommend');
    $this->get('/refund-policy')->assertSee('a riding helmet is optional, but we recommend');
});
