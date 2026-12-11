<?php

declare(strict_types=1);

namespace Stage\Chat\Codex;

use Closure;
use InvalidArgumentException;
use SensitiveParameter;
use Stage\Chat\Failure;
use Stage\Chat\FailureReason;
use Stage\Chat\Request;
use Stage\Chat\Response;
use Throwable;

/** @internal */
final readonly class Completion
{
    public function __construct(private Options $options, private ?DiagnosticReceiver $diagnosticReceiver = null)
    {
    }

    /** @param (Closure(): bool)|null $cancelled */
    public function complete(#[SensitiveParameter] Request $request, #[SensitiveParameter] ?Closure $cancelled, #[SensitiveParameter] ?JpegImage $image, #[SensitiveParameter] Events $events, bool $liveSearch = false): Response
    {
        $diagnostic = new Diagnostic(DiagnosticClass::Unknown);
        try {
            return $this->run($request, $cancelled, $image, $events, $diagnostic, $liveSearch);
        } catch (Failure $failure) {
            $diagnostic = match ($failure->reason) {
                FailureReason::Timeout => new Diagnostic(DiagnosticClass::Timeout),
                FailureReason::Cancelled => new Diagnostic(DiagnosticClass::Cancelled),
                FailureReason::InvalidResponse => new Diagnostic(DiagnosticClass::InvalidResponse),
                FailureReason::Unavailable => $events->diagnostic() ?? $diagnostic,
            };
            try {
                $this->diagnosticReceiver?->receive($diagnostic);
            } catch (Throwable) {
            }
            throw $failure;
        }
    }

    /** @param (Closure(): bool)|null $cancelled */
    private function run(#[SensitiveParameter] Request $request, #[SensitiveParameter] ?Closure $cancelled, #[SensitiveParameter] ?JpegImage $image, #[SensitiveParameter] Events $events, Diagnostic &$diagnostic, bool $liveSearch): Response
    {
        try {
            ModelCatalog::verify($this->options);
            if ($liveSearch) {
                SearchModel::verify($this->options);
            }
        } catch (InvalidArgumentException) {
            $diagnostic = new Diagnostic(DiagnosticClass::ModelCatalog);
            throw new Failure(FailureReason::Unavailable);
        }
        $profile = new Profile($this->options, $liveSearch);
        $process = new Process();
        $deadline = hrtime(true) / 1e9 + $this->options->timeoutSeconds;
        $version = '';
        $process->run(
            [$this->options->binary, '--version'], '', $profile->environment(), $this->options->workingDirectory,
            $deadline, 1024, static function (string $chunk) use (&$version): void { $version .= $chunk; }, $cancelled,
        );
        $versions = $liveSearch ? ['codex-cli 0.159.3'] : ['codex-cli 0.159.2', 'codex-cli 0.159.3', 'codex-cli 0.160.0', 'codex-cli 0.167.0'];
        if (!in_array(trim($version), $versions, true)) {
            $diagnostic = new Diagnostic(DiagnosticClass::CliVersion);
            throw new Failure(FailureReason::Unavailable);
        }

        $file = $image === null ? null : ImageFile::create($image);
        try {
            $process->run(
                $profile->command($request, $file?->path), $profile->input($request), $profile->environment(), $this->options->workingDirectory,
                $deadline, $this->options->maxOutputBytes, $events->receive(...), $cancelled,
            );

            return $events->response();
        } finally {
            $file?->close();
        }
    }
}
