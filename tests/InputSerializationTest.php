<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Tests;

use PHPUnit\Framework\TestCase;
use SDKGenerator\Runtime\{ApiClient, CookieParams, DTO, FormBody, Headers, Omitted, QueryParams};
use SDKGenerator\Runtime\Security\SecurityCredentials;
use SDKGenerator\Runtime\Tests\Fixtures\FakeTransport;
use SDKGenerator\Runtime\Tests\Support\Cfg;
use SDKGenerator\Runtime\Transport\HttpResponse;

final class InputSerializationTest extends TestCase
{
    private function client(FakeTransport $transport): ApiClient
    {
        return new class(Cfg::make('https://example.test', transport: $transport, securityCredentials: new SecurityCredentials(['Key' => 'auth/value']))) extends ApiClient {
            protected const array SECURITY_SCHEMES = ['Key' => ['type' => 'apiKey', 'scheme' => null, 'location' => 'query', 'parameterName' => 'key']];
            public function sendInputs(mixed $body = Omitted::Value, ?QueryParams $query = null, ?Headers $headers = null, ?CookieParams $cookies = null, bool $form = false, bool $secure = false): void
            {
                $this->executeInputs(['method' => 'POST', 'path' => '/items', 'success' => [204], 'security' => $secure ? [['Key' => []]] : [],
                    'requestMediaType' => $form ? 'application/x-www-form-urlencoded' : 'application/json'], body: $body, query: $query, headers: $headers, cookies: $cookies);
            }
        };
    }

    public function testTheActualHttpPathDispatchesToEachObjectsOwnSerializer(): void
    {
        $counts = (object) ['body' => 0, 'query' => 0, 'headers' => 0, 'cookies' => 0, 'form' => 0];
        $body = new class($counts) extends DTO {
            public function __construct(private object $counts) {}
            public function toJsonForRequest(): string { ++$this->counts->body; return '{"name":"Ana"}'; }
        };
        $query = new class($counts) extends QueryParams {
            public function __construct(private object $counts) {}
            public function toArray(): array { throw new \LogicException('The caller must use my wire serializer.'); }
            public function __toString(): string { ++$this->counts->query; return 'tags=a&tags=b'; }
        };
        $headers = new class($counts) extends Headers {
            public function __construct(private object $counts) {}
            public function toArray(): array { ++$this->counts->headers; return ['X-Own' => 'prepared']; }
        };
        $cookies = new class($counts) extends CookieParams {
            public function __construct(private object $counts) {}
            public function toArray(): array { throw new \LogicException('The caller must use my Cookie serializer.'); }
            public function __toString(): string { ++$this->counts->cookies; return 'session=own'; }
        };
        $transport = new FakeTransport(new HttpResponse(204, ''));
        $client = $this->client($transport);
        $client->sendInputs($body, $query, $headers, $cookies);
        self::assertSame(['body' => 1, 'query' => 1, 'headers' => 1, 'cookies' => 1, 'form' => 0], (array) $counts);
        self::assertSame('https://example.test/items?tags=a&tags=b', $transport->sent[0]['url']);
        self::assertSame('{"name":"Ana"}', $transport->sent[0]['body']);
        self::assertSame('prepared', $transport->sent[0]['headers']['X-Own']);
        self::assertSame('session=own', $transport->sent[0]['headers']['Cookie']);
        $form = new class($counts) extends FormBody {
            public function __construct(private object $counts) {}
            public function __toString(): string { ++$this->counts->form; return 'name=Ana+Maria'; }
        };
        $client->sendInputs($form, form: true);
        self::assertSame('name=Ana+Maria', $transport->sent[1]['body']);
        self::assertSame(1, $counts->form);
    }

    public function testTypedInputsOwnFormatsWireNamesContentAndSecurityPrecedence(): void
    {
        $query = new class extends QueryParams {
            public const array OPERATION_FIELDS = ['query' => ['tags' => 'tags', '7' => 'code', 'key' => 'key']];
            protected const array SERIALIZATION = ['tags' => 'multi'];
            protected const array ALLOW_RESERVED = ['key'];
            public array $tags = ['a', 'b'];
            public string $code = 'seven';
            public string $key = 'user/value';
        };
        $headers = new class extends Headers {
            public const array OPERATION_FIELDS = ['header' => ['7' => 'code', 'X-Names' => 'names', 'X-Data' => 'data']];
            protected const array SERIALIZATION = ['X-Names' => 'csv'];
            protected const array CONTENT = ['X-Data' => 'application/json'];
            public string $code = 'seven';
            public array $names = ['Ana', 'Bob'];
            public int $data = 42;
        };
        $cookies = new class extends CookieParams {
            public const array OPERATION_FIELDS = ['cookie' => ['session' => 'session']];
            protected const array CONTENT = ['session' => 'text/plain'];
            public string $session = 'raw/value';
        };
        self::assertSame('tags=a&tags=b&7=seven&key=user/value', (string) $query);
        self::assertSame([7 => 'seven', 'X-Names' => 'Ana,Bob', 'X-Data' => '42'], $headers->toArray());
        self::assertSame("7: seven\r\nX-Names: Ana,Bob\r\nX-Data: 42", (string) $headers);
        self::assertSame('session=raw/value', (string) $cookies);
        $transport = new FakeTransport(new HttpResponse(204, ''));
        $this->client($transport)->sendInputs(query: $query, headers: $headers, cookies: $cookies, secure: true);
        self::assertSame('https://example.test/items?tags=a&tags=b&7=seven&key=auth%2Fvalue', $transport->sent[0]['url']);
        self::assertSame('seven', $transport->sent[0]['headers'][7]);
        self::assertSame('Ana,Bob', $transport->sent[0]['headers']['X-Names']);
        self::assertSame('42', $transport->sent[0]['headers']['X-Data']);
        self::assertSame('session=raw/value', $transport->sent[0]['headers']['Cookie']);
    }

    public function testJsonRequestSerializationPreservesDirectionalFieldsAndFormSchemaReuse(): void
    {
        $dto = new class extends DTO {
            protected const array READ_ONLY_FIELDS = ['id'];
            protected const array WRITE_ONLY_FIELDS = ['secret'];
            public int $id = 7;
            public string $name = 'Ana Maria';
            public string $secret = 'token';
        };
        self::assertSame('{"id":7,"name":"Ana Maria"}', (string) $dto);
        self::assertSame('{"name":"Ana Maria","secret":"token"}', $dto->toJsonForRequest());
        $transport = new FakeTransport(new HttpResponse(204, ''));
        $client = $this->client($transport);
        $client->sendInputs($dto);
        $client->sendInputs($dto, form: true);
        self::assertSame('{"name":"Ana Maria","secret":"token"}', $transport->sent[0]['body']);
        self::assertSame('name=Ana+Maria&secret=token', $transport->sent[1]['body']);
    }
    public function testNumericHeaderNamesSurviveSecurityMergingAndPsr7(): void
    {
        $security = \SDKGenerator\Runtime\Security\SecurityApplier::apply(
            new SecurityCredentials(['Number' => 'seven', 'Bearer' => 'token']),
            [['Number' => [], 'Bearer' => []]],
            ['Number' => ['type' => 'apiKey', 'scheme' => null, 'location' => 'header', 'parameterName' => '7'],
                'Bearer' => ['type' => 'http', 'scheme' => 'bearer', 'location' => null, 'parameterName' => null]],
        );
        $request = new \GuzzleHttp\Psr7\Request('GET', 'https://example.test', $security->headers);
        self::assertSame('seven', $request->getHeaderLine('7'));
        self::assertSame('Bearer token', $request->getHeaderLine('Authorization'));
    }

}
