<?php

declare(strict_types=1);

namespace App\DTOs;

/**
 * What one link-preview image shows. Its path is named after that, so an edited list gets a new URL and link previews
 * pick up the change.
 */
final readonly class ShareImage
{
    public const int WIDTH = 1200;

    public const int HEIGHT = 630;

    /** Bump when the drawing changes, so every image is made again. */
    private const int DESIGN = 1;

    private const int POSTERS = 6;

    /**
     * @param list<string> $posters Poster URLs, at most six.
     */
    private function __construct(
        public string $directory,
        public string $title,
        public string $subtitle,
        public array $posters,
    ) {}

    public static function forList(PublishedList $published): self
    {
        $posters = array_map(static fn (array $title): string => $title['movie']->poster, $published->titles);

        return new self(
            'share/lists/' . $published->list->slug,
            $published->list->title,
            count($published->titles) . ' picks. How many have you seen?',
            array_slice($posters, 0, self::POSTERS),
        );
    }

    /**
     * The index shows the top pick of each list first, then the second picks, until the wall is full.
     *
     * @param list<PublishedList> $published
     */
    public static function forIndex(array $published): self
    {
        $posters = [];

        for ($rank = 0; $rank < self::POSTERS && count($posters) < self::POSTERS; $rank++) {
            foreach (array_column(array_map(static fn (PublishedList $list): array => array_slice($list->titles, $rank, 1), $published), 0) as $title) {
                $posters[] = $title['movie']->poster;
            }
        }

        return new self(
            'share/index',
            'Hand-picked movie and series lists',
            count($published) . ' lists. How many have you seen?',
            array_slice($posters, 0, self::POSTERS),
        );
    }

    public function path(): string
    {
        $content = [self::DESIGN, $this->title, $this->subtitle, $this->posters];

        return $this->directory . '/' . sha1(serialize($content)) . '.jpg';
    }
}
