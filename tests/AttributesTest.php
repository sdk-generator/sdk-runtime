<?php
declare(strict_types=1);

namespace SDKRuntime\Tests;

use Attribute;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use SDKRuntime\Attributes\{Discriminator, Length, NullableField, Range, Required, Validator, Wire};
use SDKRuntime\Models\{DTO, Model, ValidationException};
use SDKRuntime\Request\Headers;
use TypedArray\TypedArray;

#[Attribute(Attribute::TARGET_PROPERTY)]
final class Lowercase implements Validator
{
    public static int $instances = 0;

    public function __construct()
    {
        ++self::$instances;
    }

    public function validate(mixed $value): ?string
    {
        return strtolower($value) === $value ? null : 'lowercase';
    }
}

#[Attribute(Attribute::TARGET_PROPERTY)]
final class Unrelated
{
    public function __construct()
    {
        throw new \LogicException('Unrelated attribute instantiated');
    }
}

final class UntypedValues extends TypedArray {}

final class AttributesTest extends TestCase
{
    public function testRangeIncludesBothBoundsAndIdentifiesTheFailedLimit(): void
    {
        $range = new Range(min: -1.5, max: 0);
        self::assertNull($range->validate(-1.5));
        self::assertNull($range->validate(0));
        self::assertSame('minValue', $range->validate(-2));
        self::assertSame('maxValue', $range->validate(0.5));
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testDuplicateWireNamesFailOnFirstUse(bool $read): void
    {
        $message = new class extends DTO {
            #[Wire('id')]
            public int $external = 1;
            public int $id = 2;
        };

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Duplicate wire name: id');
        $read ? $message::hydrate((object) ['id' => 3]) : $message->payload();
    }

    public function testRequiredRejectsNullOnlyOnSendWithoutNeedingAnAlias(): void
    {
        $template = new class extends DTO {
            #[Required]
            public ?string $id;
        };
        $message = $template::hydrate((object) ['id' => null]);
        self::assertNull($message->id);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('id failed nullable validation');
        $message->payload();
    }

    public function testAliasesAndAttributeOrderDoNotChangeNullability(): void
    {
        $message = new class extends DTO {
            #[Wire('display-name')]
            public ?string $name = null;

            #[NullableField, Required]
            public ?string $id = null;

            #[Required, NullableField]
            public ?string $code = null;
        };
        self::assertSame(['display-name' => null, 'id' => null, 'code' => null], (array) $message->payload());
    }

    public function testPlainObjectsPreserveKeysAndPrepareNestedDTOsWithoutMutatingThem(): void
    {
        $message = new class extends DTO {
            public \stdClass $data;
        };
        $child = new class extends DTO {
            #[Required, Wire('display-name')]
            public string $name = 'Ana';
        };
        $external = new class extends \stdClass {};
        $message->data = (object) ['0' => $child, 'other' => $external];
        $prepared = Model::outgoing([$message, $message->data]);

        self::assertSame('Ana', $prepared[0]->data->{'0'}->{'display-name'});
        self::assertEquals($prepared[0]->data, $prepared[1]);
        self::assertSame($external, $prepared[1]->other);
        self::assertSame($child, $message->data->{'0'});

        unset($child->name);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('name failed required validation');
        $message->payload();
    }

    public function testSendFirstDoesNotPrepareTypesOrCacheValues(): void
    {
        $message = new class extends DTO {
            #[Unrelated, Required, Wire('display-name'), Lowercase]
            public string $name;
        };
        $before = Lowercase::$instances;
        $message->name = 'ana';
        self::assertSame(['display-name' => 'ana'], (array) $message->payload());
        $cache = (new ReflectionMethod(DTO::class, 'read'))->getStaticVariables()['cache'];
        self::assertArrayNotHasKey($message::class, $cache);

        $received = $message::hydrate((object) ['display-name' => 'eva']);
        self::assertSame('eva', $received->name);
        self::assertSame($before + 1, Lowercase::$instances);
        $received->name = 'Eva';
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('failed lowercase validation');
        $received->payload();
    }

    public function testHydrateFirstSharesAttributesAndChecksOnlyOnSend(): void
    {
        $template = new class extends DTO {
            #[Wire('some-name'), Lowercase]
            public string $name;
        };
        $before = Lowercase::$instances;
        $received = $template::hydrate((object) ['some-name' => 'INVALID']);
        $received->name = 'ok';
        self::assertSame(['some-name' => 'ok'], (array) $received->payload());
        $template::hydrate((object) ['some-name' => 'other'])->payload();
        self::assertSame($before + 1, Lowercase::$instances);
    }

    public function testUnannotatedClassRemembersEvenAnEmptyResult(): void
    {
        $value = new class extends DTO {
            public string $name = 'demo';
            public static string $ignore = 'static';
        };
        self::assertSame(['name' => 'demo'], (array) $value->payload());
        $cache = (new ReflectionClass(Model::class))->getStaticPropertyValue('attributeCache');
        self::assertSame([], $cache[$value::class]);
        self::assertSame('new', $value::hydrate((object) ['name' => 'new'])->name);
    }

    public function testDiscriminatorUsesTheCurrentValueAndNotThePreviousClass(): void
    {
        $template = new class extends DTO {
            #[Required, Wire('contact'), Discriminator('kind', ['a' => Home::class, 'b' => Office::class])]
            public Home|Office $address;
        };
        foreach (['a' => Home::class, 'b' => Office::class] as $kind => $class) {
            $input = (object) ['contact' => (object) ['kind' => $kind]];
            $dto = $template::hydrate($input);
            self::assertInstanceOf($class, $dto->address);
            self::assertEquals($input, $dto->payload());
        }
        $this->expectException(\UnexpectedValueException::class);
        $template::hydrate((object) ['contact' => (object) ['kind' => 'unknown']]);
    }

    public function testTypedArraysWithoutAnItemTypeKeepTheirKeys(): void
    {
        $template = new class extends DTO {
            public UntypedValues $values;
        };
        foreach ([['a' => 1, 5 => 'two'], [4 => false]] as $values) {
            $input = (object) ['values' => $values];
            self::assertEquals($input, $template::hydrate($input)->payload());
        }
    }

    public function testOverriddenHeaderUsesItsOwnAttributes(): void
    {
        $base = new BaseHeaders(['x-name' => 'abcdef']);
        self::assertSame(['X-Name' => 'abcdef'], $base->toArray());
        $derived = new class extends BaseHeaders {
            #[Required, Wire('X-Name'), Length(max: 3)]
            public string $name;
        };
        self::assertSame(['X-Name' => 'abc'], $derived->toArray(['x-name' => 'abc']));
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('failed maxLength validation');
        $derived->toArray(['x-name' => 'abcdef']);
    }
}

final class Home extends DTO
{
    public string $kind;
}

final class Office extends DTO
{
    public string $kind;
}

class BaseHeaders extends Headers
{
    #[Required, Wire('X-Name')]
    public string $name;
}
