<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Tests;

use PHPUnit\Framework\TestCase;
use SDKGenerator\Runtime\DTO;
use SDKGenerator\Runtime\Hydrator;
use TypedArray\FloatArray;
use TypedArray\IntegerArray;

final class HydratorScalarsTest extends TestCase
{
    public function testTheScalarFastPathKeepsIntegersAndFloatsDistinct(): void
    {
        $hydrate = static fn (): array => [
            Hydrator::scalars([1], IntegerArray::class, 'int')?->toArray(),
            Hydrator::scalars([1.0], FloatArray::class, 'float')?->toArray(),
            Hydrator::scalars([1.0], IntegerArray::class, 'int'),
            Hydrator::scalars([1], FloatArray::class, 'float'),
        ];
        $expected = [[1], [1.0], null, null];

        self::assertSame($expected, $hydrate());
        self::assertSame($expected, DTO::readingResponse($hydrate));
    }
}
