<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\CuratedList;
use App\Exceptions\InvalidCuratedListException;
use Illuminate\Support\Facades\Cache;

/**
 * Reads the hand-picked lists in resources/lists. Parsed lists are cached under a hash of the files, so an edited
 * file is picked up on the next request.
 */
final class CuratedListRepository
{
    /** @var array<string, CuratedList>|null */
    private ?array $lists = null;

    public function __construct(private readonly string $directory) {}

    /**
     * @return array<string, CuratedList> Keyed by slug, in file name order.
     */
    public function all(): array
    {
        if ($this->lists !== null) {
            return $this->lists;
        }

        $files = glob($this->directory . '/*.php');
        $files = is_array($files) ? $files : [];
        sort($files);
        $fingerprint = sha1(implode('|', array_map(static fn (string $file): string => $file . ':' . sha1_file($file), $files)));

        /** @var array<string, CuratedList> $lists */
        $lists = Cache::rememberForever('curated-lists:' . $fingerprint, fn (): array => $this->parse($files));

        return $this->lists = $lists;
    }

    public function find(string $slug): ?CuratedList
    {
        return $this->all()[$slug] ?? null;
    }

    /**
     * @param  list<string>               $files
     * @return array<string, CuratedList>
     */
    private function parse(array $files): array
    {
        $lists = [];

        foreach ($files as $file) {
            $slug = basename($file, '.php');
            $data = (static fn (): mixed => require $file)();

            if (! is_array($data)) {
                throw InvalidCuratedListException::because($slug, 'the file must return an array');
            }

            $lists[$slug] = CuratedList::fromArray($slug, $data);
        }

        return $lists;
    }
}
