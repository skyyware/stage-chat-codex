#!/usr/bin/env php
<?php

declare(strict_types=1);

if (($argv[1] ?? '') === '--version') {
    fwrite(STDOUT, "codex-cli 0.159.3\n");
    exit(0);
}

$directory = getenv('CODEX_HOME');
if ($directory === false) {
    exit(9);
}
file_put_contents($directory . '/fixture.pid', (string) getmypid());
$input = stream_get_contents(STDIN);
$request = json_decode($input === false ? '' : $input, true, 32, JSON_THROW_ON_ERROR);
if (!is_array($request) || !isset($request['context']) || !is_string($request['context'])) {
    exit(8);
}
$mode = $request['context'];
if ($mode === 'hang') {
    sleep(5);
    exit(0);
}
if ($mode === 'overflow') {
    fwrite(STDOUT, str_repeat('x', 300000));
    sleep(5);
    exit(0);
}
$events = [['type' => 'turn.started']];
if ($mode !== 'absent') {
    $item = ['id' => 'search-1', 'type' => 'web_search', 'query' => 'PRIVATE_QUERY',
        'action' => ['type' => 'search', 'query' => 'PRIVATE_QUERY'],
        'results' => [['type' => 'text_result', 'url' => 'https://example.com/item', 'title' => 'PRIVATE_RESULT']]];
    $events[] = ['type' => 'item.started', 'item' => ['id' => 'search-1', 'type' => 'web_search']];
    if ($mode === 'empty') {
        $item['results'] = [];
    }
    if ($mode === 'hosted') {
        unset($item['results']);
    }
    if ($mode === 'absent-action') {
        unset($item['action']);
    }
    if ($mode === 'failed') {
        $item['status'] = 'failed';
    }
    if ($mode === 'malformed') {
        $item['results'] = 'PRIVATE_BAD_RECEIPT';
    }
    if ($mode === 'open-only') {
        $item['action'] = ['type' => 'open_page', 'url' => 'https://example.com/item'];
    }
    if ($mode === 'reference-only') {
        $item['action'] = ['type' => 'other'];
    }
    if ($mode !== 'pending') {
        $events[] = ['type' => 'item.completed', 'item' => $item];
    }
    if ($mode === 'duplicate') {
        $events[] = ['type' => 'item.completed', 'item' => $item];
    }
    if (in_array($mode, ['open-reference', 'open-url', 'find-reference', 'find-url', 'navigation-missing-results', 'navigation-failed', 'unknown-action'], true)) {
        $navigation = ['id' => 'navigation-2', 'type' => 'web_search', 'action' => ['type' => 'other'], 'results' => []];
        if ($mode === 'open-url') {
            $navigation['action'] = ['type' => 'open_page', 'url' => 'https://example.com/item'];
        }
        if (in_array($mode, ['find-reference', 'find-url'], true)) {
            $navigation['action'] = ['type' => 'find_in_page', 'url' => $mode === 'find-url' ? 'https://example.com/item' : null, 'pattern' => 'Synthetic'];
        }
        if ($mode === 'navigation-missing-results') {
            unset($navigation['results']);
        }
        if ($mode === 'navigation-failed') {
            $navigation['status'] = 'failed';
        }
        if ($mode === 'unknown-action') {
            $navigation['action'] = ['type' => 'unknown'];
        }
        $events[] = ['type' => 'item.started', 'item' => ['id' => 'navigation-2', 'type' => 'web_search']];
        $events[] = ['type' => 'item.completed', 'item' => $navigation];
    }
    if ($mode === 'foreign-tool') {
        $events[] = ['type' => 'item.started', 'item' => ['type' => 'command_execution']];
    }
    if ($mode === 'turn-error') {
        $events[] = ['type' => 'item.completed', 'item' => ['type' => 'error', 'message' => 'PRIVATE_ERROR']];
    }
}
$events[] = ['type' => 'item.completed', 'item' => ['type' => 'agent_message', 'text' => json_encode([
    'answer' => 'PRIVATE_ANSWER', 'received' => $request, 'argv' => $argv,
], JSON_THROW_ON_ERROR)]];
$events[] = ['type' => 'turn.completed'];
$output = implode("\n", array_map(static fn (array $event): string => json_encode($event, JSON_THROW_ON_ERROR), $events));
foreach (str_split($output, 47) as $chunk) {
    fwrite(STDOUT, $chunk);
}
