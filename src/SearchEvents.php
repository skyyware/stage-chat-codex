<?php

declare(strict_types=1);

namespace Stage\Chat\Codex;

use SensitiveParameter;
use Stage\Chat\Failure;
use Stage\Chat\FailureReason;

/** @internal */
final class SearchEvents
{
    /** @var array<string, bool> */
    private array $items = [];
    private int $completedSearches = 0;

    /** @param array<mixed> $item */
    public function receive(string $event, #[SensitiveParameter] array $item): void
    {
        $id = $item['id'] ?? null;
        if (!is_string($id) || trim($id) === '' || strlen($id) > 256 || ($this->items[$id] ?? false)) {
            throw new Failure(FailureReason::InvalidResponse);
        }
        if ($event !== 'item.completed') {
            $this->items[$id] = false;
            return;
        }
        if (!array_key_exists($id, $this->items)) {
            throw new Failure(FailureReason::InvalidResponse);
        }

        if (isset($item['status']) && $item['status'] !== 'completed') {
            throw new Failure(FailureReason::InvalidResponse);
        }
        $results = $item['results'] ?? null;
        if (!is_array($results) || !array_is_list($results)) {
            throw new Failure(FailureReason::InvalidResponse);
        }
        $action = $item['action'] ?? null;
        if (!is_array($action)) {
            throw new Failure(FailureReason::InvalidResponse);
        }
        switch ($action['type'] ?? null) {
            case 'search':
                $queries = $action['queries'] ?? [$action['query'] ?? $item['query'] ?? null];
                if (!is_array($queries) || !array_is_list($queries) || $queries === []) {
                    throw new Failure(FailureReason::InvalidResponse);
                }
                foreach ($queries as $query) {
                    if (!is_string($query) || trim($query) === '') {
                        throw new Failure(FailureReason::InvalidResponse);
                    }
                }
                $this->completedSearches++;
                break;
            case 'open_page':
            case 'find_in_page':
                if (!is_string($action['url'] ?? null) || trim($action['url']) === '') {
                    throw new Failure(FailureReason::InvalidResponse);
                }
                break;
            default:
                throw new Failure(FailureReason::InvalidResponse);
        }
        $this->items[$id] = true;
    }

    public function verify(): void
    {
        if ($this->completedSearches === 0 || in_array(false, $this->items, true)) {
            throw new Failure(FailureReason::InvalidResponse);
        }
    }

    public function count(): int
    {
        return $this->completedSearches;
    }
}
