<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\CuratedList;
use App\Exceptions\InvalidCuratedListException;
use Illuminate\Support\Facades\Cache;

/**
 * Reads the hand-picked lists in resources/lists. Parsed lists are cached for a month under a hash of the files, so an
 * edited file is picked up on the next request.
 */
final class CuratedListRepository
{
    /** Bump when CuratedList or what it holds change shape, so old cached objects are ignored. */
    private const int SCHEMA = 1;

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
        $fingerprint = sha1(implode('|', array_map(static fn (string $file): string => basename($file) . ':' . sha1_file($file), $files)));

        /** @var array<string, CuratedList> $lists */
        $lists = Cache::remember('curated-lists:v' . self::SCHEMA . ':' . $fingerprint, now()->addMonth(), fn (): array => $this->parse($files));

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
