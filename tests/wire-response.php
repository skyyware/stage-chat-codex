<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Stage\Chat\Codex\Events;
use Stage\Chat\Codex\SearchEvents;
use Stage\Chat\Failure;
use Stage\Chat\FailureReason;

$diagnostics = ($argv[1] ?? '') === 'diagnostics';
$searches = ($argv[2] ?? '') === 'live' ? new SearchEvents() : null;
$events = new Events($diagnostics, $searches);
try {
    while (!feof(STDIN)) {
        $chunk = fread(STDIN, 8192);
        if ($chunk === false) {
            exit(2);
        }
        $events->receive($chunk);
    }
    $answer = json_decode($events->response()->text, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($answer) || array_keys($answer) !== ['answer'] || !is_string($answer['answer'])) {
        throw new Failure(FailureReason::InvalidResponse);
    }
    $result = ['status' => 'complete', 'answer_sha256' => hash('sha256', $answer['answer'])];
    if ($searches !== null) {
        $result['completed_searches'] = $searches->count();
    }
} catch (Failure $failure) {
    $result = ['status' => 'failure', 'reason' => $failure->reason->value];
    if ($diagnostics) {
        $result['failure_class'] = $events->diagnostic()?->failureClass->value;
        $result['provider_http_status'] = $events->diagnostic()?->providerHttpStatus;
    }
}

fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR));
