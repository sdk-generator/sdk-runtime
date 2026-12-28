<?php
declare(strict_types=1);

namespace SDKRuntime\Tests;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use SDKClient\Response;
use SDKClient\Serializers\FormSerializer;
use SDKRuntime\Attributes\{Discriminator, Length, Range, RequestOnly, Required, ResponseOnly, Wire};
use SDKRuntime\Models\{DTO, ValidationException};
use SDKRuntime\ResponseDecoder;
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

final class ActiveCustomer extends DTO
{
    public string $id;
}

final class DeletedCustomer extends DTO
{
    public string $id;
    public true $deleted;
}

final class CustomerReference extends DTO
{
    #[Discriminator('deleted', ['true' => DeletedCustomer::class], whenMissing: ActiveCustomer::class)]
    public string|ActiveCustomer|DeletedCustomer|null $customer;
}

final class CustomerList extends TypedCollection
{
    #[Discriminator('object', [
        'customer' => new Discriminator('deleted', ['true' => DeletedCustomer::class], whenMissing: ActiveCustomer::class),
        'reference' => CustomerRef::class,
    ])]
    protected ActiveCustomer|DeletedCustomer|CustomerRef $type;
}

enum Clear: string
{
    case Value = '';
}

final class Selection extends DTO
{
    #[ResponseOnly]
    public int $id;

    #[Required, Wire('active-ids'), Length(max: 2)]
    public IntegerArray $ids;
}

final class ModelContractTest extends TestCase
{
    #[TestWith(['server-id', 7])]
    #[TestWith(['new-password', 'shadow'])]
    public function testReadOnlyFieldsAreNeverRequiredOnSendAndResponseCannotFillWriteOnly(string $wire, int|string $value): void
    {
        $template = new class extends DTO {
            #[ResponseOnly, Required, Wire('server-id')]
            public int $id;
            #[RequestOnly, Required, Wire('new-password')]
            public string $password;
        };

        $account = $template::hydrate((object) ['server-id' => 1, 'new-password' => 'hidden', 'password' => 'shadow', 'unknown' => 'extra']);
        self::assertSame(1, $account->id);
        self::assertFalse(isset($account->password));
        $account->$wire = $value;
        $account->password = 'changed';
        self::assertEquals((object) ['new-password' => 'changed', 'unknown' => 'extra'], $account->payload());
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

    public function testExpandableCustomerWithAnOptionalBooleanTag(): void
    {
        $active = (object) ['customer' => (object) ['id' => 'cus_1']];
        $deleted = (object) ['customer' => (object) ['id' => 'cus_2', 'deleted' => true]];
        self::assertInstanceOf(ActiveCustomer::class, CustomerReference::hydrate($active)->customer);
        $charge = CustomerReference::hydrate($deleted);
        self::assertInstanceOf(DeletedCustomer::class, $charge->customer);
        self::assertEquals($deleted, $charge->payload());
        self::assertSame('cus_3', CustomerReference::hydrate((object) ['customer' => 'cus_3'])->customer);
        self::assertNull(CustomerReference::hydrate((object) ['customer' => null])->customer);
    }

    public function testRootAndNestedCollectionsShareTheItemSelectorUnlessOverridden(): void
    {
        $json = '[{"object":"customer","id":"a"},{"object":"customer","id":"b","deleted":true},{"object":"reference","customer-id":"c"}]';
        $response = new Response(new \GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'application/json'], $json));
        $items = ResponseDecoder::decode($response, CustomerList::class);
        self::assertInstanceOf(ActiveCustomer::class, $items[0]);
        self::assertInstanceOf(DeletedCustomer::class, $items[1]);
        self::assertInstanceOf(CustomerRef::class, $items[2]);
        self::assertSame('c', $items[2]->id);

        $template = new class extends DTO {
            public CustomerList $all;
            #[Discriminator('kind', ['active' => ActiveCustomer::class])]
            public CustomerList $selected;
        };
        $nested = $template::hydrate((object) [
            'all' => json_decode($json),
            'selected' => [(object) ['kind' => 'active', 'id' => 'd']],
        ]);
        self::assertEquals($items, $nested->all);
        self::assertSame('d', $nested->selected[0]->id);
    }

    #[TestWith([null])]
    #[TestWith([false])]
    #[TestWith([1])]
    #[TestWith(['unknown'])]
    #[TestWith([[]])]
    public function testPresentInvalidTagNeverSelectsTheMissingBranch(mixed $tag): void
    {
        $this->expectException(\UnexpectedValueException::class);
        CustomerReference::hydrate((object) ['customer' => (object) ['deleted' => $tag]]);
    }

    public function testBooleanTagsKeepTheirNativeType(): void
    {
        $choice = new Discriminator('deleted', ['false' => ActiveCustomer::class]);
        self::assertSame(ActiveCustomer::class, $choice->resolve((object) ['deleted' => false]));
        $this->expectException(\TypeError::class);
        CustomerReference::hydrate((object) ['customer' => (object) ['deleted' => 'true']]);
    }

    public function testAnSdkCanClearAMapWithAnEmptyBackedEnum(): void
    {
        $body = new class extends DTO {
            public TypedMap|Clear $metadata;
        };
        self::assertSame('', FormSerializer::serialize($body->payload()));
        $body->metadata = new class(['key' => 'value']) extends TypedMap {
            protected string $type;
        };
        self::assertSame('metadata%5Bkey%5D=value', FormSerializer::serialize($body->payload()));
        $body->metadata = Clear::Value;
        self::assertSame('metadata=', FormSerializer::serialize($body->payload()));
    }

    public function testDeclaredMapAndDynamicFieldsPreserveTheirKeys(): void
    {
        $template = new class extends DTO {
            #[ResponseOnly, Wire('server-id')]
            public int $id;

            public CustomerMap $others;
        };

        $ref = (object) ['customer-id' => 'c1'];
        $map = (object) ['id' => $ref, 'others' => $ref, '0' => $ref];
        $dto = $template::hydrate((object) ['server-id' => 1, 'id' => $ref, 'others' => $map, 'new' => $map]);
        self::assertSame(1, $dto->id);
        self::assertInstanceOf(CustomerRef::class, $dto->others['id']);
        self::assertEquals((object) ['others' => $map, 'new' => $map], $dto->payload());
        $dto->others['others']->id = 'c2';
        $updated = (array) $dto->payload();
        self::assertSame('c2', $updated['others']->others->{'customer-id'});
        self::assertSame('c1', $updated['new']->others->{'customer-id'});
    }

    public function testLengthChecksTheEditedCollectionOnlyWhenSending(): void
    {
        $selection = Selection::hydrate((object) ['id' => 3, 'active-ids' => [1, 1, 1]]);
        self::assertSame(3, $selection->id);
        unset($selection->ids[2]);
        $selection->ids[0] = 2;
        self::assertSame(['active-ids' => [2, 1]], (array) $selection->payload());
        $selection->ids[] = 2;
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('ids failed maxItems validation');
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
