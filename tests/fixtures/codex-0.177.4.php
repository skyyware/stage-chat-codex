#!/usr/bin/env php
<?php

declare(strict_types=1);

if (($argv[1] ?? '') === '--version') {
    fwrite(STDOUT, "codex-cli 0.177.4\n");
    exit(0);
}

require __DIR__ . (in_array('web_search="live"', $argv, true) ? '/search.php' : '/codex.php');
