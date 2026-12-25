<?php

declare(strict_types=1);

use App\Filament\Resources\RideEvents\RideEventResource;
use App\Models\RideEvent;
use App\Models\User;

/*
| Uploaded photos show a preview in the admin forms. The upload field draws
| it in a blob: worker, which the panel's CSP has to allow (config/csp.php).
*/

it('previews an uploaded photo in the admin', function (): void {
    $event = RideEvent::factory()->create(['cover_image' => 'camp.jpg']);
    $this->actingAs(User::factory()->admin()->withMfa()->create());

    $page = visit(RideEventResource::getUrl('edit', ['record' => $event], panel: 'admin'))->page();
    waitForText($page, 'Media and SEO');
    waitForLivewire($page);
    pressOnce($page, 'Media and SEO', 'tab');

    $page->locator('.filepond--image-preview canvas')->first()->waitFor(['state' => 'visible', 'timeout' => E2E_WAIT_MS]);

    expect($page->evaluate('() => document.querySelector(".filepond--image-preview canvas").width > 1'))->toBeTrue();
});
