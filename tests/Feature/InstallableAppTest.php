<?php

declare(strict_types=1);

it('can be installed from another site', function (): void {
    $manifest = json_decode((string) file_get_contents(public_path('app.webmanifest')), associative: true);

    // A changed id would make existing installs a different app.
    expect($manifest['id'])->toBe('/')
        // The host serves .webmanifest as text/plain, which browsers refuse when installing from another site.
        ->and(file_get_contents(public_path('.htaccess')))
        ->toContain('AddType application/manifest+json .webmanifest');
});

it('never lets the service worker be cached', function (): void {
    expect(file_get_contents(public_path('.htaccess')))
        ->toContain('<FilesMatch "^sw\\.js$">')
        ->toContain('Header set Cache-Control "no-cache"');
});
