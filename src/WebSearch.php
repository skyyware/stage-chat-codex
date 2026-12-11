<?php

declare(strict_types=1);

namespace Stage\Chat\Codex;

use Closure;
use SensitiveParameter;
use Stage\Chat\Request;

final readonly class WebSearch
{
    public function __construct(private Options $options, private ?DiagnosticReceiver $diagnosticReceiver = null)
    {
        SearchModel::verify($options);
    }

    /** @param (Closure(): bool)|null $cancelled */
    public function search(#[SensitiveParameter] Request $request, #[SensitiveParameter] ?Closure $cancelled = null): SearchResult
    {
        $searches = new SearchEvents();
        $response = new Completion($this->options, $this->diagnosticReceiver)->complete(
            $request, $cancelled, null, new Events($this->diagnosticReceiver !== null, $searches), true,
        );

        return new SearchResult($response->text, $searches->count());
    }
}
