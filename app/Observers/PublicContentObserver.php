<?php

declare(strict_types=1);

namespace App\Observers;

use App\Events\ImageUploaded;
use App\Events\PublicContentChanged;
use Illuminate\Database\Eloquent\Model;

/**
 * Attached to every model that feeds public pages (#[ObservedBy]).
 * Refreshes caches, and sends newly uploaded images to the responsive
 * variant pipeline (cover images, OG images, image blocks in "body").
 */
final class PublicContentObserver
{
    private const IMAGE_ATTRIBUTES = ['cover_image', 'og_image'];

    public function saved(Model $model): void
    {
        foreach ($this->newUploads($model) as $path) {
            ImageUploaded::dispatch('site', $path);
        }

        PublicContentChanged::dispatch();
    }

    public function deleted(Model $model): void
    {
        PublicContentChanged::dispatch();
    }

    /**
     * @return list<string>
     */
    private function newUploads(Model $model): array
    {
        $paths = [];

        foreach (self::IMAGE_ATTRIBUTES as $attribute) {
            if ($model->wasChanged($attribute) || $model->wasRecentlyCreated) {
                $paths[] = $model->getAttribute($attribute);
            }
        }

        if ($model->wasChanged('body') || $model->wasRecentlyCreated) {
            $body = $model->getAttribute('body');

            foreach (is_array($body) ? $body : [] as $block) {
                if (is_array($block) && ($block['type'] ?? null) === 'image') {
                    $paths[] = $block['data']['image'] ?? null;
                }
            }
        }

        // Product gallery: [{image, alt}, ...].
        if ($model->wasChanged('gallery') || $model->wasRecentlyCreated) {
            $gallery = $model->getAttribute('gallery');

            foreach (is_array($gallery) ? $gallery : [] as $item) {
                if (is_array($item)) {
                    $paths[] = $item['image'] ?? null;
                }
            }
        }

        // Event content blocks (decided 2026-11-22): photos blocks hold [{image, alt}, ...], flow parts one image each.
        if ($model->wasChanged('blocks') || $model->wasRecentlyCreated) {
            $blocks = $model->getAttribute('blocks');

            foreach (is_array($blocks) ? $blocks : [] as $block) {
                $list = match (is_array($block) ? ($block['type'] ?? null) : null) {
                    'photos' => 'images',
                    'flow' => 'parts',
                    default => null,
                };

                if ($list !== null) {
                    foreach ((array) ($block['data'][$list] ?? []) as $item) {
                        $paths[] = is_array($item) ? ($item['image'] ?? null) : null;
                    }
                }
            }
        }

        // Only admin uploads; shipped photos already have variants from the build.
        return array_values(array_unique(array_filter(
            $paths,
            fn (mixed $path): bool => is_string($path) && str_starts_with($path, 'uploads/'),
        )));
    }
}
