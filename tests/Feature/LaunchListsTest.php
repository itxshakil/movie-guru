<?php

declare(strict_types=1);

use App\DTOs\CuratedList;
use App\Services\CuratedListRepository;

test('every list in resources/lists is valid and sized for its title', function (): void {
    config()->set('lists.path', resource_path('lists'));

    $lists = resolve(CuratedListRepository::class)->all();

    expect($lists)->toHaveCount(12)
        ->and($lists['films-to-see-in-your-lifetime']->entries)->toHaveCount(50);

    foreach ($lists as $slug => $list) {
        $count = count($list->entries);

        if (str_starts_with($slug, 'top-10-')) {
            expect($count)->toBe(10, $slug);
        } elseif ($slug !== 'films-to-see-in-your-lifetime') {
            expect($count)->toBeGreaterThanOrEqual(8, $slug)->toBeLessThanOrEqual(20, $slug);
        }
    }
});

test('list copy uses plain dashes, never em dashes', function (): void {
    config()->set('lists.path', resource_path('lists'));

    $copy = array_map(
        static fn (CuratedList $list): string => implode(' ', [$list->title, $list->intro, $list->description, ...array_column($list->entries, 'why')]),
        resolve(CuratedListRepository::class)->all(),
    );

    expect(implode(' ', $copy))->not->toContain('—');
});
