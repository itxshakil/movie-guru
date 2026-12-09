<?php

declare(strict_types=1);

beforeEach(function (): void {
    $this->sitemapPath = public_path('sitemap.xml');
    $this->originalSitemap = is_file($this->sitemapPath) ? file_get_contents($this->sitemapPath) : null;
});

afterEach(function (): void {
    if ($this->originalSitemap !== null) {
        file_put_contents($this->sitemapPath, $this->originalSitemap);
    } elseif (is_file($this->sitemapPath)) {
        unlink($this->sitemapPath);
    }
});

test('the sitemap lists published curated lists only', function (): void {
    useCuratedLists([
        'top-thrillers' => curatedListData(['updated_on' => '2026-11']),
        'hidden-list' => curatedListData(['entries' => array_map(
            static fn (int $number): array => ['imdb_id' => sprintf('tt%07d', $number), 'why' => 'Why.'],
            range(11, 18),
        )]),
    ]);
    storeListTitles();

    $this->artisan('sitemap:generate')->assertSuccessful();

    $sitemap = (string) file_get_contents($this->sitemapPath);
    expect($sitemap)->toContain(url('/lists') . '</loc>')
        ->and($sitemap)->toMatch('#<loc>' . preg_quote(url('/lists/top-thrillers'), '#') . '</loc>\s*<lastmod>2026-11-01#')
        ->and($sitemap)->not->toContain('/lists/hidden-list');
});
