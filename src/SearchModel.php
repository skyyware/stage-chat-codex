<?php

declare(strict_types=1);

namespace Stage\Chat\Codex;

use InvalidArgumentException;

/** @internal */
enum SearchModel: string
{
    case Astra = 'gpt-6-astra';
    case Astra63 = 'gpt-6.3-astra';

    public function cliVersion(): string
    {
        return match ($this) {
            self::Astra => '0.159.3',
            self::Astra63 => '0.177.4',
        };
    }

    public function path(): string
    {
        return __DIR__ . '/../resources/search-model-' . $this->cliVersion() . '.json';
    }

    public static function verify(Options $options, bool $liveSearch = true): ?self
    {
        $model = self::tryFrom($options->model);
        if (!$liveSearch && $model !== self::Astra63) {
            return null;
        }
        if ($model === null || $options->reasoningEffort !== 'medium') {
            throw new InvalidArgumentException('Select a supported Astra model with medium reasoning.');
        }
        $path = $model->path();
        clearstatcache(true, $path);
        if ($liveSearch) {
            if ($options->serviceTier !== null || $options->modelCatalogPath !== null) {
                throw new InvalidArgumentException('Web search requires the default tier and no catalog override.');
            }
        } elseif ($options->modelCatalogPath === null || realpath($options->modelCatalogPath) !== realpath($path)
            || !in_array($options->serviceTier, [null, 'fast'], true)) {
            throw new InvalidArgumentException('Astra 6.3 planning requires the packaged catalog and the default or Fast tier.');
        }
        $digest = match ($model) {
            self::Astra => 'fc9a5146bd1632a3b77eb64d6f41fc73ff3f59a71901d23d3811b76507bed662',
            self::Astra63 => 'f24811ac7f3405565d630f504f1a4e142b74510963b759f1ad08bcf217f6a4cf',
        };
        $mode = @fileperms($path);
        if (!is_file($path) || is_link($path) || $mode === false || ($mode & 0022) !== 0
            || @hash_file('sha256', $path) !== $digest) {
            throw new InvalidArgumentException('The packaged search model catalog is unavailable or changed.');
        }
        return $model;
    }
}
