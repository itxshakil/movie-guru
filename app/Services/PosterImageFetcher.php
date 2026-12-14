<?php

declare(strict_types=1);

namespace App\Services;

use GdImage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Downloads a poster for drawing on. Anything that is not an image served over HTTPS gives null.
 */
final readonly class PosterImageFetcher
{
    public function fetch(string $url): ?GdImage
    {
        if (! str_starts_with($url, 'https://')) {
            return null;
        }

        try {
            $response = Http::connectTimeout(3)->timeout(10)->get($url);
        } catch (ConnectionException $connectionException) {
            report($connectionException);

            return null;
        }

        if (! $response->successful() || getimagesizefromstring($response->body()) === false) {
            return null;
        }

        $image = imagecreatefromstring($response->body());

        return $image === false ? null : $image;
    }
}
