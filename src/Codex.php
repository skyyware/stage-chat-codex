<?php

declare(strict_types=1);

namespace Stage\Chat\Codex;

use Closure;
use SensitiveParameter;
use Stage\Chat\Connector;
use Stage\Chat\Request;
use Stage\Chat\Response;

final readonly class Codex implements Connector
{
    public function __construct(private Options $options, private ?DiagnosticReceiver $diagnosticReceiver = null)
    {
    }

    /** @param (Closure(): bool)|null $cancelled */
    public function complete(#[SensitiveParameter] Request $request, #[SensitiveParameter] ?Closure $cancelled = null, #[SensitiveParameter] ?JpegImage $image = null): Response
    {
        return new Completion($this->options, $this->diagnosticReceiver)->complete(
            $request, $cancelled, $image, new Events($this->diagnosticReceiver !== null),
        );
    }
}
