<?php
declare(strict_types=1);

use SDKRuntime\Tests\Support\ApiSnapshot;

require __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../tests/Support/ApiSnapshot.php';

$snapshot = ApiSnapshot::render(__DIR__ . '/../src');
if (($argv[1] ?? null) === '--write') {
    if (file_put_contents(__DIR__ . '/../tests/Fixtures/public-api.txt', $snapshot) === false) {
        exit(1);
    }
} else {
    echo $snapshot;
}
