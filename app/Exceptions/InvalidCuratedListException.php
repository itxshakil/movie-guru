<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class InvalidCuratedListException extends RuntimeException
{
    public static function because(string $slug, string $reason): self
    {
        return new self(sprintf('Curated list "%s" is invalid: %s', $slug, $reason));
    }
}
