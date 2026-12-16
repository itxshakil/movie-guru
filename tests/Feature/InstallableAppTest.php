<?php

declare(strict_types=1);

it('can be installed from another site', function (): void {
    $manifest = json_decode((string) file_get_contents(public_path('manifest.json')), associative: true);

    // A changed id would make existing installs a different app.
    expect($manifest['id'])->toBe('/')
        // The host serves .webmanifest as text/plain, which browsers refuse; .json is served as JSON.
        ->and(file_get_contents(resource_path('views/app.blade.php')))
        ->toContain('<link rel="manifest" href="/manifest.json"');
});
