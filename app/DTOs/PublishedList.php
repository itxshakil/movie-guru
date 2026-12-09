<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Models\MovieDetail;
use Carbon\CarbonImmutable;

/**
 * A curated list ready to show: every title is stored and, for a platform list, streams on its platform.
 */
final readonly class PublishedList
{
    /**
     * @param list<array{rank: int, why: string, movie: MovieDetail}> $titles    In ranked order.
     * @param CarbonImmutable|null                                    $checkedOn When the platform was last checked, for platform lists.
     */
    public function __construct(
        public CuratedList $list,
        public array $titles,
        public ?CarbonImmutable $checkedOn,
    ) {}
}
