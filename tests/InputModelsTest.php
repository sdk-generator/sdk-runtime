<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Tests;

use PHPUnit\Framework\TestCase;
use SDKGenerator\Runtime\DTO;
use SDKGenerator\Runtime\FormBody;
use SDKGenerator\Runtime\FormSerializer;
use SDKGenerator\Runtime\Headers;
use SDKGenerator\Runtime\Model;
use SDKGenerator\Runtime\QueryParams;

final class InputModelsTest extends TestCase
{
    public function testAnUninitializedParameterAndExplicitNullRemainDistinct(): void
    {
        $query = new class extends QueryParams {
            public const array OPERATION_FIELDS = ['query' => ['email' => 'email']];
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
            public const array OPERATION_FIELDS = ['header' => ['on-behalf-of' => 'onBehalfOf']];
            public string $onBehalfOf = 'subuser1';
        };
        self::assertSame(['on-behalf-of' => 'subuser1'], $headers->toArray());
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

    public function testFormBodiesStillEnforceRequiredFields(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        new class extends FormBody {
            public const array REQUIRED_FIELDS = ['email'];
            public string $email;
        };
    }
}
