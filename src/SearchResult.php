<?php

declare(strict_types=1);

namespace Stage\Chat\Codex;

use SensitiveParameter;

final readonly class SearchResult
{
    public function __construct(#[SensitiveParameter] public string $text, public int $completedSearches)
    {
    }

    /** @return array{completedSearches: int} */
    public function __debugInfo(): array
    {
        return ['completedSearches' => $this->completedSearches];
    }
}
