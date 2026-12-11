<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Tests;

use SDKGenerator\Runtime\DTO;
use SDKGenerator\Runtime\Hydrator;
use PHPUnit\Framework\TestCase;

final class ModelsLine extends DTO
{
    public string $sku;
}

/** @extends \TypedArray\TypedArray<string> */
final class ShortCodes extends \TypedArray\TypedArray
{
    protected string $expected_type = 'string';
    protected array $item_rules = ['maxLength' => 2];
}

final class HydratorModelsTest extends TestCase
{
    public function testAModelIsBuiltFromEachJsonObjectInOrder(): void
    {
        $models = Hydrator::models([(object) ['sku' => 'a'], (object) ['sku' => 'b']], ModelsLine::class);
        self::assertSame(['a', 'b'], array_map(static fn (ModelsLine $line): string => $line->sku, $models));
    }

    public function testAnItemThatIsNotAnObjectIsRefused(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        Hydrator::models([(object) ['sku' => 'a'], 'x'], ModelsLine::class);
    }

    public function testAListOfScalarsIsBuiltAsTheCollectionAndChecksItsRules(): void
    {
        $codes = Hydrator::scalars(['ES', 'PT'], ShortCodes::class, 'string');
        self::assertInstanceOf(ShortCodes::class, $codes);
        self::assertSame(['ES', 'PT'], $codes->getArrayCopy());
        self::assertNull(Hydrator::scalars(['ES', 7], ShortCodes::class, 'string'), 'the general path decides');
        self::assertNull(Hydrator::scalars(['a' => 'ES'], ShortCodes::class, 'string'), 'not a list');

        $this->expectException(\TypedArray\RuleViolation::class);
        Hydrator::scalars(['SPAIN'], ShortCodes::class, 'string');
    }

    public function testAListReadFromAnAnswerIsTrusted(): void
    {
        $codes = DTO::readingResponse(static fn (): mixed => Hydrator::scalars(['SPAIN'], ShortCodes::class, 'string'));
        self::assertInstanceOf(ShortCodes::class, $codes);
    }
}
