<?php

declare(strict_types=1);

namespace App\DTOs;

/**
 * One slow query shape and how often it was slow on a day.
 */
final readonly class SlowQuery
{
    public function __construct(
        public string $sql,
        public int $count,
        public float $slowestMs,
    ) {}
}
