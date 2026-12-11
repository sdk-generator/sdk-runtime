<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Tests;

use PHPUnit\Framework\TestCase;
use SDKGenerator\Runtime\DTO;
use SDKGenerator\Runtime\FormBody;
use SDKGenerator\Runtime\FormSerializer;
use SDKGenerator\Runtime\Headers;
use SDKGenerator\Runtime\JsonHydrator;
use SDKGenerator\Runtime\Model;
use SDKGenerator\Runtime\QueryParams;

final class InputModelsTest extends TestCase
{
    public function testAnUninitializedParameterAndExplicitNullRemainDistinct(): void
    {
        $query = new class extends QueryParams {
            public ?string $email;
        };
        self::assertInstanceOf(Model::class, $query);
        self::assertNotInstanceOf(\JsonSerializable::class, $query);
        self::assertSame([], $query->toArray());
        $query->email = null;
        self::assertSame(['email' => null], $query->toArray());
        $query->email = 'a@b.com';
        self::assertSame(['email' => 'a@b.com'], $query->toArray());
        unset($query->email);
        self::assertSame([], $query->toArray());
    }

    public function testHeaderNamesUseTheirWireMapping(): void
    {
        $headers = new class extends Headers {
            #[\SDKGenerator\Runtime\Wire('on-behalf-of')] public string $onBehalfOf = 'subuser1';
        };
        self::assertSame(['on-behalf-of' => 'subuser1'], $headers->toArray());
    }

    public function testParametersCanSkipWireLookupAndKeepInitializedValues(): void
    {
        $query = new class extends QueryParams {
            protected const bool USES_WIRE_ATTRIBUTES = false;

            public ?int $limit;
            public ?int $offset = null;

            public function wireValues(): array
            {
                throw new \LogicException('Wire lookup must be skipped for this class.');
            }
        };

        self::assertSame(['offset' => null], $query->toArray());
        $query->limit = 20;
        self::assertSame('limit=20', $query->toQueryString());
    }

    public function testAFormBodyAcceptsNamedFieldsAndReusesNestedDtoSerialization(): void
    {
        $address = new class extends DTO { public string $city = 'Madrid'; };
        $body = new class(email: 'a@b.com', address: $address) extends FormBody {
            public string $email;
            public DTO $address;
            public ?string $name;
        };
        self::assertNotInstanceOf(\JsonSerializable::class, $body);
        self::assertSame('email=a%40b.com&address%5Bcity%5D=Madrid', FormSerializer::encode($body, ['address' => 'nested']));
        self::assertArrayNotHasKey('name', $body->initializedProperties());
    }

    public function testAFormBodyKeepsModelAsItsDirectParent(): void
    {
        self::assertSame(Model::class, get_parent_class(FormBody::class));
    }

    public function testAPlainModelIsNotAJsonHydrationTarget(): void
    {
        $model = new class extends Model {
            public string $name;
        };
        self::assertFalse(method_exists(Model::class, 'assignMember'));
        $this->expectException(\UnexpectedValueException::class);
        JsonHydrator::decode('{"name":"Ada"}', $model::class);
    }

    public function testAFormDoesNotHydrateAnObjectIntoADtoField(): void
    {
        $this->expectException(\TypeError::class);
        new class(address: (object) ['city' => 'Madrid']) extends FormBody {
            public DTO $address;
        };
    }

    public function testFormBodiesStillEnforceRequiredFields(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        new class extends FormBody {
            public const array REQUIRED_FIELDS = ['email'];
            public string $email;
        };
    }
}
