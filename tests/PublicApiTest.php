<?php
declare(strict_types=1);

namespace SDKRuntime\Tests;

use PHPUnit\Framework\TestCase;
use SDKRuntime\Tests\Support\ApiSnapshot;

final class PublicApiTest extends TestCase
{
    public function testRuntimeApiMatchesTheReviewedSnapshot(): void
    {
        $expected = file_get_contents(__DIR__ . '/Fixtures/public-api.txt');
        self::assertNotFalse($expected);
        self::assertSame(
            str_replace("\r\n", "\n", $expected),
            ApiSnapshot::render(__DIR__ . '/../src'),
            'Review any change to the SDK contract before running php ci/api-snapshot.php --write.',
        );
    }
}
