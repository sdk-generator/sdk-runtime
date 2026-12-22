<?php
declare(strict_types=1);

namespace SDKRuntime\Tests;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use SDKRuntime\Attributes\{AdditionalProperties, Discriminator, Range, RequestOnly, Required, ResponseOnly, Schema, Wire};
use SDKRuntime\Models\{DTO, ValidationException};
use TypedArray\{IntegerArray, TypedCollection, TypedMap};

final class CustomerRef extends DTO
{
    #[Wire('customer-id'), Required]
    public string $id;
}

final class CustomerRefs extends TypedCollection
{
    protected CustomerRef|string $type;
}

final class CustomerMap extends TypedMap
{
    protected CustomerRef $type;
}

#[Schema('{"required":["active-ids"],"properties":{"active-ids":{"uniqueItems":true},"id":false}}')]
final class Selection extends DTO
{
    #[ResponseOnly]
    public int $id;

    #[Wire('active-ids')]
    public IntegerArray $ids;
}

final class ModelContractTest extends TestCase
{
    public function testReadOnlyFieldsAreNeverRequiredOnSendAndResponseCannotFillWriteOnly(): void
    {
        $template = new class extends DTO {
            #[ResponseOnly, Required, Wire('server-id')]
            public int $id;
            #[RequestOnly, Required, Wire('new-password')]
            public string $password;
        };

        $account = $template::hydrate((object) ['server-id' => 1, 'new-password' => 'hidden', 'unknown' => 'ignored']);
        self::assertSame(1, $account->id);
        self::assertFalse(isset($account->password));
        $account->password = 'changed';
        self::assertSame(['new-password' => 'changed'], (array) $account->payload());
        unset($account->id, $account->password);
        $this->expectExceptionMessage('password failed required validation');
        $this->expectException(ValidationException::class);
        $account->payload();
    }

    public function testMixedReferencesUseNativeScalarsAndTheOnlyDtoBranch(): void
    {
        $template = new class extends DTO {
            public string|CustomerRef|null $customer;
            public CustomerRefs $refs;
        };
        $ref = (object) ['customer-id' => 'c1'];
        $input = (object) ['customer' => $ref, 'refs' => ['c2', $ref]];
        $value = $template::hydrate($input);
        self::assertInstanceOf(CustomerRef::class, $value->customer);
        self::assertSame('c2', $value->refs[0]);
        self::assertInstanceOf(CustomerRef::class, $value->refs[1]);
        self::assertEquals($input, $value->payload());
        self::assertSame('c3', $template::hydrate((object) ['customer' => 'c3'])->customer);
        self::assertNull($template::hydrate((object) ['customer' => null])->customer);
        $this->expectException(\TypeError::class);
        $template::hydrate((object) ['customer' => 123]);
    }

    public function testAdditionalKeysAreOptInTypedAndCannotShadowDeclaredWireNames(): void
    {
        $template = new class extends DTO {
            #[ResponseOnly, Wire('server-id')]
            public int $id;

            #[AdditionalProperties]
            public CustomerMap $others;
        };

        $ref = (object) ['customer-id' => 'c1'];
        $dto = $template::hydrate((object) ['server-id' => 1, 'id' => $ref, 'others' => $ref]);
        self::assertSame(1, $dto->id);
        self::assertInstanceOf(CustomerRef::class, $dto->others['id']);
        self::assertEquals((object) ['id' => $ref, 'others' => $ref], $dto->payload());
        $dto->others['others']->id = 'c2';
        self::assertSame('c2', ((array) $dto->payload())['others']->{'customer-id'});
        $dto->others['server-id'] = $dto->others['id'];
        $this->expectException(ValidationException::class);
        $dto->payload();
    }

    public function testSchemaChecksTheFinalWireObjectOnlyWhenSending(): void
    {
        $selection = Selection::hydrate((object) ['id' => 3, 'active-ids' => [1, 1]]);
        self::assertSame(3, $selection->id);
        $selection->ids[0] = 2;
        self::assertSame(['active-ids' => [2, 1]], (array) $selection->payload());
        $selection->ids[] = 2;
        $this->expectException(ValidationException::class);
        $selection->payload();
    }

    #[TestWith([392.4, 0.00001, null])]
    #[TestWith([1000000.12345, 0.00001, null])]
    #[TestWith([0.3, 0.1, null])]
    #[TestWith([0.31, 0.1, 'multipleOf'])]
    #[TestWith([1.084201, 0.00001, 'multipleOf'])]
    #[TestWith([PHP_INT_MAX, 2, 'multipleOf'])]
    public function testMultipleOf(int|float $value, int|float $step, ?string $expected): void
    {
        self::assertSame($expected, (new Range(multipleOf: $step))->validate($value));
    }

    public function testMissingTagCannotBeMistakenForAnEmptyTag(): void
    {
        $choice = new Discriminator('kind', ['' => CustomerRef::class]);
        self::assertSame(CustomerRef::class, $choice->resolve((object) ['kind' => '']));
        $this->expectException(\UnexpectedValueException::class);
        $choice->resolve(new \stdClass());
    }
}
