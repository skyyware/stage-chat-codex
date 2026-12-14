<?php

declare(strict_types=1);

namespace Stage\Chat\Codex\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stage\Chat\Codex\Codex;
use Stage\Chat\Codex\Options;
use Stage\Chat\Codex\SearchResult;
use Stage\Chat\Codex\WebSearch;
use Stage\Chat\Failure;
use Stage\Chat\FailureReason;
use Stage\Chat\Message;
use Stage\Chat\Request;
use Stage\Chat\Role;

final class WebSearchTest extends TestCase
{
    private string $root;
    private const string ASTRA63_CATALOG = __DIR__ . '/../resources/search-model-0.177.4.json';

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__) . '/.runtime/search-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/work', 0700, true);
        mkdir($this->root . '/codex', 0700);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root . '/codex/*') ?: [] as $path) {
            unlink($path);
        }
        rmdir($this->root . '/codex');
        rmdir($this->root . '/work');
        rmdir($this->root);
    }

    public function testSearchRequiresBackendReceiptAndKeepsInputOutOfArguments(): void
    {
        $result = new WebSearch($this->options())->search($this->request('success'));
        self::assertSame(1, $result->completedSearches);
        $answer = json_decode($result->text, true, 32, JSON_THROW_ON_ERROR);
        self::assertIsArray($answer);
        self::assertIsArray($answer['argv']);
        self::assertContains('web_search="live"', $answer['argv']);
        self::assertContains('features.code_mode_host=false', $answer['argv']);
        self::assertContains('features.standalone_web_search=true', $answer['argv']);
        self::assertStringNotContainsString('PRIVATE_CRITERION', json_encode($answer['argv'], JSON_THROW_ON_ERROR));
        self::assertSame(['.', '..'], scandir($this->root . '/work'));
        $this->assertChildStopped();
    }

    public function testEmptyResultsStillProveAnExecutedSearch(): void
    {
        self::assertSame(1, new WebSearch($this->options())->search($this->request('empty'))->completedSearches);
    }

    #[DataProvider('astra63Profiles')]
    public function testAstra63KeepsTheRequestedProfile(bool $search, ?string $tier): void
    {
        $options = new Options(__DIR__ . '/fixtures/codex-0.177.4.php', $this->root . '/work', $this->root . '/codex',
            'gpt-6.3-astra', __DIR__ . '/fixtures/answer.json', reasoningEffort: 'medium',
            serviceTier: $tier, modelCatalogPath: $search ? null : self::ASTRA63_CATALOG);
        if ($search) {
            $result = new WebSearch($options)->search($this->request('open-reference'));
            self::assertSame(1, $result->completedSearches);
        } else {
            $result = new Codex($options)->complete($this->request('plan'));
        }
        $answer = json_decode($result->text, true, 32, JSON_THROW_ON_ERROR);
        self::assertIsArray($answer);
        self::assertIsArray($answer['argv']);
        $args = $answer['argv'];
        self::assertContains('gpt-6.3-astra', $args);
        self::assertNotContains('gpt-6-astra', $args);
        self::assertContains('model_reasoning_effort="medium"', $args);
        self::assertContains($search ? 'web_search="live"' : 'web_search="disabled"', $args);
        self::assertSame($tier === 'fast', in_array('service_tier="fast"', $args, true));
        self::assertSame($search, in_array('features.standalone_web_search=true', $args, true));
        $catalogs = array_values(array_filter($args, static fn (mixed $arg): bool => is_string($arg) && str_starts_with($arg, 'model_catalog_json=')));
        self::assertCount(1, $catalogs);
        $path = json_decode(substr($catalogs[0], strlen('model_catalog_json=')), true, 2, JSON_THROW_ON_ERROR);
        self::assertIsString($path);
        self::assertSame(realpath(self::ASTRA63_CATALOG), realpath($path));
        $this->assertChildStopped();
    }

    /** @return iterable<string, array{bool, ?string}> */
    public static function astra63Profiles(): iterable
    {
        yield 'search' => [true, null];
        yield 'planning' => [false, null];
        yield 'Fast evaluation' => [false, 'fast'];
    }

    #[DataProvider('rejectedProfiles')]
    public function testRejectedProfileNeverStartsACompletion(string $binary, string $model, bool $search, ?string $catalog, string $effort, string $diagnostic): void
    {
        if ($catalog === 'substitute') {
            $catalog = $this->root . '/codex/substitute.json';
            copy(self::ASTRA63_CATALOG, $catalog);
            file_put_contents($catalog, "\n", FILE_APPEND);
            chmod($catalog, 0600);
        }
        $options = new Options(__DIR__ . '/fixtures/' . $binary, $this->root . '/work', $this->root . '/codex',
            $model, __DIR__ . '/fixtures/answer.json', reasoningEffort: $effort, modelCatalogPath: $catalog);
        $receiver = new RecordingReceiver();
        try {
            if ($search) {
                new WebSearch($options, $receiver)->search($this->request('success'));
            } else {
                new Codex($options, $receiver)->complete($this->request('plan'));
            }
            self::fail('Unexpected completion with an unverified profile.');
        } catch (Failure $failure) {
            self::assertSame(FailureReason::Unavailable, $failure->reason);
        }
        self::assertSame($diagnostic, $receiver->received[0]->failureClass->value);
        self::assertFileDoesNotExist($this->root . '/codex/fixture.pid');
    }

    /** @return iterable<string, array{string, string, bool, ?string, string, string}> */
    public static function rejectedProfiles(): iterable
    {
        yield 'old CLI for new search' => ['search.php', 'gpt-6.3-astra', true, null, 'medium', 'cli_version'];
        yield 'old CLI for new planning' => ['search.php', 'gpt-6.3-astra', false, self::ASTRA63_CATALOG, 'medium', 'cli_version'];
        yield 'new CLI for old search' => ['codex-0.177.4.php', 'gpt-6-astra', true, null, 'medium', 'cli_version'];
        yield 'new CLI for unrelated model' => ['codex-0.177.4.php', 'gpt-6-luna', false, null, 'medium', 'cli_version'];
        yield 'no catalog' => ['codex-0.177.4.php', 'gpt-6.3-astra', false, null, 'medium', 'model_catalog'];
        yield 'altered catalog copy' => ['codex-0.177.4.php', 'gpt-6.3-astra', false, 'substitute', 'medium', 'model_catalog'];
        yield 'other effort' => ['codex-0.177.4.php', 'gpt-6.3-astra', false, self::ASTRA63_CATALOG, 'high', 'model_catalog'];
    }

    public function testAstra63SearchRejectsEvenAPackagedCatalogOverride(): void
    {
        $options = new Options(__DIR__ . '/fixtures/codex-0.177.4.php', $this->root . '/work', $this->root . '/codex',
            'gpt-6.3-astra', __DIR__ . '/fixtures/answer.json', reasoningEffort: 'medium', modelCatalogPath: self::ASTRA63_CATALOG);
        $this->expectException(InvalidArgumentException::class);
        new WebSearch($options);
    }

    #[DataProvider('navigationModes')]
    public function testNavigationKeepsTheCompletedSearchWithoutCountingAsAnother(string $mode): void
    {
        $result = new WebSearch($this->options())->search($this->request($mode));
        self::assertSame(1, $result->completedSearches);
        self::assertStringContainsString('PRIVATE_ANSWER', $result->text);
        $this->assertChildStopped();
    }

    /** @return iterable<string, array{string}> */
    public static function navigationModes(): iterable
    {
        foreach (['open-reference', 'open-url', 'find-reference', 'find-url'] as $mode) {
            yield $mode => [$mode];
        }
    }

    #[DataProvider('invalidReceipts')]
    public function testClaimedIncompleteFailedAndForeignToolActivityCannotPass(string $mode): void
    {
        try {
            new WebSearch($this->options())->search($this->request($mode));
            self::fail('Expected a rejected search result.');
        } catch (Failure $failure) {
            self::assertSame(FailureReason::InvalidResponse, $failure->reason);
            self::assertStringNotContainsString('PRIVATE', $failure->getMessage());
            self::assertNull($failure->getPrevious());
        }
        $this->assertChildStopped();
    }

    /** @return iterable<string, array{string}> */
    public static function invalidReceipts(): iterable
    {
        foreach (['absent', 'absent-action', 'hosted', 'pending', 'failed', 'malformed', 'duplicate', 'open-only', 'reference-only', 'navigation-missing-results', 'navigation-failed', 'unknown-action', 'foreign-tool', 'turn-error', 'overflow'] as $mode) {
            yield $mode => [$mode];
        }
    }

    public function testSearchEvidenceDoesNotCarryIntoTheNextRequest(): void
    {
        $search = new WebSearch($this->options());
        self::assertSame(1, $search->search($this->request('success'))->completedSearches);
        $this->expectException(Failure::class);
        $search->search($this->request('absent'));
    }

    public function testStandardConnectorStillRejectsSearchEvents(): void
    {
        $this->expectException(Failure::class);
        new Codex($this->options())->complete($this->request('success'));
    }

    public function testCancellationStopsTheSearchProcess(): void
    {
        $path = $this->root . '/codex/fixture.pid';
        try {
            new WebSearch($this->options())->search($this->request('hang'), static fn (): bool => is_file($path));
            self::fail('Expected cancellation.');
        } catch (Failure $failure) {
            self::assertSame(FailureReason::Cancelled, $failure->reason);
        }
        $this->assertChildStopped();
    }

    public function testSearchDeadlineStopsTheProcess(): void
    {
        try {
            new WebSearch($this->options(timeout: 1.0))->search($this->request('hang'));
            self::fail('Expected timeout.');
        } catch (Failure $failure) {
            self::assertSame(FailureReason::Timeout, $failure->reason);
        }
        $this->assertChildStopped();
    }

    public function testUnknownCliIsRejectedBeforeSearch(): void
    {
        $this->expectException(Failure::class);
        new WebSearch($this->options(binary: 'unsupported.php'))->search($this->request('success'));
    }

    #[DataProvider('unsupportedSelections')]
    public function testSearchCannotExpandTheFixedModelSelection(string $model, string $reasoning, ?string $tier): void
    {
        $options = new Options(__DIR__ . '/fixtures/search.php', $this->root . '/work', $this->root . '/codex',
            $model, __DIR__ . '/fixtures/answer.json', reasoningEffort: $reasoning, serviceTier: $tier);
        $this->expectException(InvalidArgumentException::class);
        new WebSearch($options);
    }

    /** @return iterable<string, array{string, string, ?string}> */
    public static function unsupportedSelections(): iterable
    {
        yield 'model' => ['different-model', 'medium', null];
        yield 'effort' => ['gpt-6-astra', 'high', null];
        yield 'tier' => ['gpt-6-astra', 'medium', 'fast'];
        yield 'unverified Astra' => ['gpt-6.2-astra', 'medium', null];
        yield 'Astra alias' => ['gpt-6.3-astra-latest', 'medium', null];
        yield '6.3 effort' => ['gpt-6.3-astra', 'low', null];
        yield '6.3 tier' => ['gpt-6.3-astra', 'medium', 'fast'];
    }

    public function testDebugOutputDoesNotExposeAnswerText(): void
    {
        $result = new SearchResult('PRIVATE_RESULT', 1);
        self::assertSame(['completedSearches' => 1], $result->__debugInfo());
    }

    private function options(string $binary = 'search.php', float $timeout = 2.0): Options
    {
        return new Options(__DIR__ . '/fixtures/' . $binary, $this->root . '/work', $this->root . '/codex',
            'gpt-6-astra', __DIR__ . '/fixtures/answer.json', timeoutSeconds: $timeout, reasoningEffort: 'medium');
    }

    private function request(string $mode): Request
    {
        return new Request('Return the result as JSON.', $mode, [new Message(Role::User, 'PRIVATE_CRITERION')]);
    }

    private function assertChildStopped(): void
    {
        $pid = file_get_contents($this->root . '/codex/fixture.pid');
        self::assertNotFalse($pid);
        self::assertFalse(posix_kill((int) $pid, 0));
    }
}
