<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\PublishedList;

/**
 * Describes the list pages to search engines as schema.org data: what is ranked, and where the page sits on the site.
 */
final readonly class ListStructuredData
{
    /**
     * @return array<string, mixed>
     */
    public function forList(PublishedList $published): array
    {
        $title = $published->list->title;

        return $this->graph(
            $title,
            array_map(static fn (array $pick): array => [
                'name' => $pick['movie']->title,
                'url' => route('movie.detail.full', $pick['movie']->imdb_id),
            ], $published->titles),
            [['name' => $title, 'url' => route('lists.show', $published->list->slug)]],
        );
    }

    /**
     * @param  list<PublishedList>  $published
     * @return array<string, mixed>
     */
    public function forIndex(array $published): array
    {
        return $this->graph(
            'Hand-picked movie and series lists',
            array_map(static fn (PublishedList $list): array => [
                'name' => $list->list->title,
                'url' => route('lists.show', $list->list->slug),
            ], $published),
        );
    }

    /**
     * @param  list<array{name: string, url: string}> $items  In ranked order.
     * @param  list<array{name: string, url: string}> $crumbs The breadcrumb after Home and Lists.
     * @return array<string, mixed>
     */
    private function graph(string $name, array $items, array $crumbs = []): array
    {
        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'ItemList',
                    'name' => $name,
                    'numberOfItems' => count($items),
                    'itemListElement' => array_map(static fn (array $item, int $index): array => [
                        '@type' => 'ListItem',
                        'position' => $index + 1,
                        'url' => $item['url'],
                        'name' => $item['name'],
                    ], $items, array_keys($items)),
                ],
                [
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => $this->breadcrumb($crumbs),
                ],
            ],
        ];
    }

    /**
     * @param  list<array{name: string, url: string}>                                  $crumbs
     * @return list<array{'@type': string, position: int, name: string, item: string}>
     */
    private function breadcrumb(array $crumbs): array
    {
        $trail = [
            ['name' => 'Home', 'url' => route('home')],
            ['name' => 'Lists', 'url' => route('lists.index')],
            ...$crumbs,
        ];

        return array_map(static fn (array $crumb, int $index): array => [
            '@type' => 'ListItem',
            'position' => $index + 1,
            'name' => $crumb['name'],
            'item' => $crumb['url'],
        ], $trail, array_keys($trail));
    }
}
