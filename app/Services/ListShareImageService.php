<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\PublishedList;
use App\DTOs\ShareImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Keeps one link-preview image for each published list and one for the lists index.
 */
final readonly class ListShareImageService
{
    private const int MIN_POSTERS = 3;

    public function __construct(
        private ListShareImageRenderer $listShareImageRenderer,
        private PosterImageFetcher $posterImageFetcher,
    ) {}

    /**
     * Draws the images that are missing. A list that fails is reported and skipped.
     *
     * @param list<PublishedList> $published
     */
    public function generate(array $published): void
    {
        $images = array_map(ShareImage::forList(...), $published);

        if ($published !== []) {
            $images[] = ShareImage::forIndex($published);
        }

        foreach ($images as $image) {
            try {
                $this->draw($image);
            } catch (Throwable $throwable) {
                report($throwable);
            }
        }
    }

    public function urlForList(PublishedList $published): ?string
    {
        return $this->url(ShareImage::forList($published));
    }

    /**
     * @param list<PublishedList> $published
     */
    public function urlForIndex(array $published): ?string
    {
        return $published === [] ? null : $this->url(ShareImage::forIndex($published));
    }

    private function url(ShareImage $image): ?string
    {
        $path = $image->path();

        return $this->disk()->exists($path) ? Storage::disk('public')->url($path) : null;
    }

    private function draw(ShareImage $image): void
    {
        $path = $image->path();

        if ($this->disk()->exists($path)) {
            return;
        }

        $posters = array_values(array_filter(array_map($this->posterImageFetcher->fetch(...), $image->posters)));

        if (count($posters) < self::MIN_POSTERS) {
            return;
        }

        $old = $this->disk()->files($image->directory);
        $this->disk()->put($path, $this->listShareImageRenderer->render($image->title, $image->subtitle, $posters));
        $this->disk()->delete($old);
    }

    private function disk(): Filesystem
    {
        return Storage::disk('public');
    }
}
