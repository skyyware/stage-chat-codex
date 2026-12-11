<?php

declare(strict_types=1);

namespace Stage\Chat\Codex;

use InvalidArgumentException;

/** @internal */
final class SearchModel
{
    public const string PATH = __DIR__ . '/../resources/search-model-0.159.3.json';
    private const string SHA256 = 'fc9a5146bd1632a3b77eb64d6f41fc73ff3f59a71901d23d3811b76507bed662';

    public static function verify(Options $options): void
    {
        if ($options->model !== 'gpt-6-astra' || $options->reasoningEffort !== 'medium'
            || $options->serviceTier !== null || $options->modelCatalogPath !== null) {
            throw new InvalidArgumentException('Web search requires gpt-6-astra, medium reasoning, the default tier and the packaged model catalog.');
        }
        clearstatcache(true, self::PATH);
        $mode = @fileperms(self::PATH);
        if (is_link(self::PATH) || $mode === false || ($mode & 0022) !== 0
            || @hash_file('sha256', self::PATH) !== self::SHA256) {
            throw new InvalidArgumentException('The packaged search model catalog is unavailable or changed.');
        }
    }
}
