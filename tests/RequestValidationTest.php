<?php
declare(strict_types=1);

namespace SDKRuntime\Tests;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\{RequestInterface, ResponseInterface};
use SDKClient\{ContentType, Hooks, Methods};
use SDKClient\Authentication\{ApiKey, Bearer};
use SDKClient\Serializers\JsonSerializer;
use SDKClient\Transport\Transport;
use SDKRuntime\{ApiClient, ApiException, Connector};
use SDKRuntime\Attributes\{Format, Length, NullableField, Pattern, Range, Required, Wire};
use SDKRuntime\Models\{DTO, Formats, ValidationException};
use SDKRuntime\Request\{Cookies, Headers, QueryParams, UriParams};
use TypedArray\{TypedArray, TypedCollection, TypedMap};

final class RecordingTransport implements Transport
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    public function __construct(public ResponseInterface $reply = new Response(204)) {}

    public function send(RequestInterface $request, bool $stream = false): ResponseInterface
    {
        $this->requests[] = $request;
        return $this->reply;
    }
}

enum Status: string
{
    case ACTIVE = 'active';
}

final class Statuses extends TypedArray
{
    protected Status $type;
}

final class Result extends DTO
{
    public Status $status;
    public Statuses $history;
    public bool $enabled;
}

final class UserHeaders extends Headers
{
    #[Required, Wire('X-Tenant'), Length(min: 2, max: 5)]
    public string $tenant;

    #[Wire('X-Minutes'), Range(min: 1)]
    public ?int $minutes;

    #[Wire('X-Content-Id'), Length(min: 1, max: 255)]
    public string $contentId;
}

final class UserQuery extends QueryParams
{
    #[Range(max: 100)]
    public ?int $limit;

    #[Format('uuid')]
    public string $cursor;

    #[Wire('search-term')]
    public string $term;
}

final class UserPath extends UriParams
{
    #[Required, Wire('user-id'), Length(min: 1)]
    public string $id;
}

final class UserCookies extends Cookies
{
    #[Required, Wire('session-id'), Pattern('^[a-z0-9]+$')]
    public ?string $token;
}

final class Address extends DTO
{
    #[Required, Wire('city-name'), Length(min: 2, max: 6)]
    public string $city;
}

final class Addresses extends TypedArray
{
    protected Address $type;
}

final class AddressList extends TypedCollection
{
    protected Address $type;
}

final class AddressMap extends TypedMap
{
    protected Address $type;
}

final class Route extends DTO
{
    public AddressList $stops;
    public AddressMap $byId;
}

final class Customer extends DTO
{
    #[Required]
    public string $name;

    #[Required, Format(Formats::EMAIL)]
    public string $email;

    #[Format('date')]
    public string $birthday;

    #[NullableField]
    public ?string $comment = null;

    #[Length(min: 1, max: 2)]
    public Addresses $addresses;
}

class ExampleApi
{
    use ApiClient { call as public; }

    public static function ping(?Connector $connector = null): void
    {
        static::call(Methods::GET, '/ping', [204 => null], connector: $connector);
    }
}

final class ChildApi extends ExampleApi {}

final class OtherApi
{
    use ApiClient;

    public static function ping(): void
    {
        static::call(Methods::GET, '/other', [204 => null]);
    }
}

/** @phpstan-type Inputs array{body?: DTO, headers?: Headers, query?: QueryParams, cookies?: Cookies, path?: UriParams} */
final class RequestValidationTest extends TestCase
{
    private RecordingTransport $http;
    private Connector $connector;

    protected function setUp(): void
    {
        $this->http = new RecordingTransport();
        $this->connector = new Connector('https://api.example.test', transport: $this->http);
    }

    public function testRequestUsesClientFormatUnlessOverridden(): void
    {
        $connector = new Connector('https://api.example.test', transport: $this->http, content_type: ContentType::XML);
        $body = Address::hydrate((object) ['city-name' => 'Madrid']);

        ExampleApi::call(Methods::POST, '/', [204 => null], $body, connector: $connector);
        ExampleApi::call(Methods::POST, '/', [204 => null], $body, 'application/vnd.example+json; charset=UTF-8', connector: $connector);
        ExampleApi::call(Methods::POST, '/', [204 => null], $body, headers: new Headers(['Content-Type' => ContentType::FORM]), connector: $connector);
        ExampleApi::call(Methods::POST, '/', [204 => null], $body, connector: $connector);

        [$xml, $json, $form, $again] = $this->http->requests;
        self::assertSame('application/xml', $xml->getHeaderLine('Content-Type'));
        self::assertStringContainsString('<city-name>Madrid</city-name>', (string) $xml->getBody());
        self::assertSame('application/vnd.example+json; charset=UTF-8', $json->getHeaderLine('Content-Type'));
        self::assertSame('{"city-name":"Madrid"}', (string) $json->getBody());
        self::assertSame('city-name=Madrid', (string) $form->getBody());
        self::assertSame((string) $xml->getBody(), (string) $again->getBody());
    }

    public function testSendingEditedCollectionsPreservesTheirJsonShapes(): void
    {
        $route = Route::hydrate(JsonSerializer::decode(
            '{"stops":[{"city-name":"Rome"},{"city-name":"Madrid"}],"byId":{"0":{"city-name":"Paris"}}}'
        ));
        unset($route->stops[0]);

        ExampleApi::call(Methods::POST, '/', [204 => null], $route, connector: $this->connector);

        self::assertSame(
            '{"stops":[{"city-name":"Madrid"}],"byId":{"0":{"city-name":"Paris"}}}',
            (string) $this->http->requests[0]->getBody(),
        );
        self::assertSame('Madrid', $route->stops[1]->city);

        unset($route->stops[1], $route->byId[0]);
        ExampleApi::call(Methods::POST, '/', [204 => null], $route, connector: $this->connector);
        self::assertSame('{"stops":[],"byId":{}}', (string) $this->http->requests[1]->getBody());
    }

    public function testOneCallWithAllFiveLocations(): void
    {
        $body = Customer::hydrate((object) [
            'name' => 'Ana',
            'email' => 'ana@example.com',
            'addresses' => (object) ['home' => (object) ['city-name' => 'Málaga']],
        ]);
        $path = new UserPath();
        $path->id = 'a/b ?';
        $query = new UserQuery(['limit' => 100, 'term' => 'A&B']);
        $headers = new UserHeaders(['x-tenant' => 'Ána', 'minutes' => 30]);
        $cookies = new UserCookies(['token' => 'abc123']);

        self::assertNull(ExampleApi::call(
            Methods::POST, '/users/{user-id}', [204 => null],
            body: $body, path: $path, headers: $headers, cookies: $cookies, query: $query, connector: $this->connector,
        ));

        self::assertCount(1, $this->http->requests);
        $request = $this->http->requests[0];
        self::assertSame('/users/a%2Fb%20%3F', $request->getUri()->getPath());
        self::assertSame('limit=100&search-term=A%26B', $request->getUri()->getQuery());
        self::assertSame('Ána', $request->getHeaderLine('X-Tenant'));
        self::assertSame('30', $request->getHeaderLine('X-Minutes'));
        self::assertSame('session-id=abc123', $request->getHeaderLine('Cookie'));
        self::assertJsonStringEqualsJsonString(
            '{"name":"Ana","email":"ana@example.com","comment":null,"addresses":{"home":{"city-name":"Málaga"}}}',
            (string) $request->getBody(),
        );
    }

    /** @return iterable<string, array{Inputs, string, string}> */
    public static function invalidInput(): iterable
    {
        yield 'required field in map' => [
            ['body' => Route::hydrate(JsonSerializer::decode('{"byId":{"0":{}}}'))], 'city', 'required',
        ];
        yield 'required DTO' => [['body' => new Customer()], 'name', 'required'];
        yield 'email' => [['body' => Customer::hydrate((object) ['name'=>'Ana', 'email'=>'invalid'])], 'email', 'format'];
        yield 'date' => [['body' => Customer::hydrate((object) ['name'=>'Ana', 'email'=>'a@test.es', 'birthday'=>'2026-02-31'])], 'birthday', 'format'];
        yield 'required header' => [['headers' => new UserHeaders()], 'tenant', 'required'];
        yield 'header length' => [['headers' => new UserHeaders(['tenant'=>'x'])], 'tenant', 'minLength'];
        yield 'numeric header' => [['headers' => new UserHeaders(['tenant'=>'Acme', 'minutes'=>0])], 'minutes', 'minValue'];
        yield 'empty header' => [['headers' => new UserHeaders(['tenant'=>'Acme', 'contentId'=>''])], 'contentId', 'minLength'];
        yield 'long header' => [['headers' => new UserHeaders(['tenant'=>'Acme', 'contentId'=>str_repeat('a', 256)])], 'contentId', 'maxLength'];
        yield 'empty list' => [['body' => Customer::hydrate((object) ['name'=>'Ana', 'email'=>'a@b.es', 'addresses'=>[]])], 'addresses', 'minItems'];
        yield 'limit' => [['query' => new UserQuery(['limit'=>101])], 'limit', 'maxValue'];
        yield 'UUID' => [['query' => new UserQuery(['cursor'=>'x'])], 'cursor', 'format'];
        yield 'missing path' => [['path' => new UserPath()], 'id', 'required'];
        yield 'empty path' => [['path' => new UserPath(['id'=>''])], 'id', 'minLength'];
        yield 'cookie' => [['cookies' => new UserCookies(['token'=>'abc; x=1'])], 'token', 'pattern'];
        yield 'null cookie' => [['cookies' => new UserCookies(['token'=>null])], 'token', 'required'];
    }

    /** @param Inputs $inputs */
    #[DataProvider('invalidInput')]
    public function testInvalidInputCannotReachTransport(array $inputs, string $field, string $rule): void
    {
        try {
            ExampleApi::call(Methods::POST, '/users', [204 => null], ...$inputs, connector: $this->connector);
            self::fail('Request accepted');
        } catch (ValidationException $error) {
            self::assertSame($field, $error->field);
            self::assertSame($rule, $error->rule);
            self::assertSame([], $this->http->requests);
        }
    }

    public function testRechecksEditedChildrenWhenResending(): void
    {
        $customer = Customer::hydrate((object) [
            'name' => 'Ana', 'email' => 'a@b.es',
            'addresses' => [(object) ['city-name'=>'x']],
        ]);
        $customer->addresses[0]->city = 'Madrid';
        ExampleApi::call(Methods::POST, '/', [204=>null], $customer, connector: $this->connector);
        unset($customer->addresses[0]->city);
        try {
            ExampleApi::call(Methods::POST, '/', [204=>null], $customer, connector: $this->connector);
            self::fail('Missing city accepted');
        } catch (ValidationException $e) {
            self::assertSame(Address::class, $e->model);
            self::assertSame('city', $e->field);
            self::assertCount(1, $this->http->requests);
        }
    }

    public function testRequiredNullableFieldMustStillBePresent(): void
    {
        $body = new class extends DTO {
            #[Required, NullableField]
            public ?string $alias;
        };
        $body->alias = null;
        self::assertSame(['alias' => null], (array) $body->payload());
        unset($body->alias);
        $this->expectException(ValidationException::class);
        $body->payload();
    }

    public function testLimitsAndFormats(): void
    {
        foreach ([1, 255] as $n) {
            $id = str_repeat('á', $n);
            $headers = new UserHeaders(['tenant'=>'Acme', 'contentId'=>$id]);
            self::assertSame($id, $headers->toArray()['X-Content-Id']);
        }
        $uuid = '10a9fc68-f8bd-43d2-b218-0388d962fd59';
        self::assertSame(['cursor'=>$uuid], (new UserQuery(['cursor'=>$uuid]))->toArray());
        $length = new Length(min: 1, max: 2);
        self::assertSame('maxItems', $length->validate([1, 2, 3]));
        self::assertSame('minItems', $length->validate(new Addresses()));
        self::assertSame('minProperties', $length->validate(new \stdClass()));
        self::assertNull($length->validate((object) ['a' => null]));
        self::assertSame('maxProperties', $length->validate((object) ['a' => 1, 'b' => 2, 'c' => 3]));
        self::assertNull((new Format('byte'))->validate('YQ=='));
        self::assertSame('format', (new Format('byte'))->validate('YQ!'));
        self::assertSame('format', (new Format('int32'))->validate(2147483648));
        self::assertNull((new Format('int64'))->validate(2147483648));
        self::assertNull((new Format('email'))->validate(10));
        self::assertNull((new Format('custom'))->validate('ok'));
        self::assertSame('format', (new Format(Formats::DATE_TIME))->validate('yesterday'));
    }

    public function testDefaultsAreValidatedAndCanBeOverridden(): void
    {
        $connector = new Connector('https://api.example.test', headers: new Headers(['x-TENANT'=>'Acme']), transport: $this->http);
        $headers = new UserHeaders();
        ExampleApi::call(Methods::GET, '/', [204=>null], headers: $headers, connector: $connector);
        self::assertSame(['Acme'], $this->http->requests[0]->getHeader('X-Tenant'));
        self::assertFalse(isset($headers->tenant));
        $headers->tenant = 'Other';
        ExampleApi::call(Methods::GET, '/', [204=>null], headers: $headers, connector: $connector);
        self::assertSame(['Other'], $this->http->requests[1]->getHeader('X-Tenant'));
        $bad = new Connector('https://api.example.test', headers: new Headers(['x-tenant'=>'X']), transport: $this->http);
        $this->expectException(ValidationException::class);
        ExampleApi::call(Methods::GET, '/', [204=>null], headers: new UserHeaders(), connector: $bad);
    }

    public function testGenericArraysKeepTheirPublicApiAndEncodeOnce(): void
    {
        $cookies = new Cookies(cookieParams: ['foo'=>'a; b']);
        $query = new QueryParams(queryParams: ['q'=>'A&B', 'tag'=>['one','two'], 'omit'=>null]);
        $path = new UriParams(uriParams: ['id'=>'Á/B']);
        $headers = new Headers(headers: ['X-Name'=>'A']);
        self::assertSame('A', $headers->getHeader('x-name'));
        self::assertSame('foo=a%3B%20b', (string) $cookies);
        self::assertSame('q=A%26B&tag=one&tag=two', (string) $query);
        self::assertSame('/%C3%81%2FB', $path->updateUri('/{id}'));
        self::assertSame('A&B', $query->getQueryParam('q'));
    }

    public function testOperationCanReplaceOrDisableTheConnectorsCredentials(): void
    {
        $connector = new Connector(
            'https://api.example.test',
            transport: $this->http,
            auth: [new Bearer('default'), ApiKey::header('X-Key', 'account')],
        );

        ExampleApi::call(Methods::GET, '/public', [204 => null], auth: [], connector: $connector);
        ExampleApi::call(Methods::GET, '/other', [204 => null], auth: [new Bearer('other')], connector: $connector);
        ExampleApi::call(Methods::GET, '/private', [204 => null], connector: $connector);

        [$public, $other, $private] = $this->http->requests;
        self::assertFalse($public->hasHeader('Authorization'));
        self::assertFalse($public->hasHeader('X-Key'));
        self::assertSame('Bearer other', $other->getHeaderLine('Authorization'));
        self::assertFalse($other->hasHeader('X-Key'));
        self::assertSame('Bearer default', $private->getHeaderLine('Authorization'));
        self::assertSame('account', $private->getHeaderLine('X-Key'));
    }

    public function testTypedHeadersCannotRestoreAuthorizationOnAPublicOperation(): void
    {
        $connector = new Connector(
            'https://api.example.test',
            headers: new Headers(['Authorization' => 'Bearer legacy', 'X-Tenant' => 'Acme']),
            transport: $this->http,
        );
        $headers = new class extends Headers {
            #[Wire('Authorization')]
            public string $token;

            #[Required, Wire('X-Tenant')]
            public string $tenant;
        };

        ExampleApi::call(Methods::GET, '/public', [204 => null], headers: $headers, auth: [], connector: $connector);
        ExampleApi::call(Methods::GET, '/private', [204 => null], headers: $headers, connector: $connector);
        [$public, $private] = $this->http->requests;
        self::assertFalse($public->hasHeader('Authorization'));
        self::assertSame('Acme', $public->getHeaderLine('X-Tenant'));
        self::assertSame('Bearer legacy', $private->getHeaderLine('Authorization'));

        $required = new class extends Headers {
            #[Required]
            public string $authorization;
        };
        $this->expectException(ValidationException::class);
        ExampleApi::call(Methods::GET, '/public', [204 => null], headers: $required, auth: [], connector: $connector);
    }

    public function testRouteOnceBeforeAuthenticationAndHydrateOnlyTheFinalResponse(): void
    {
        $events = [];
        $transport = $this->createMock(Transport::class);
        $transport->expects(self::exactly(2))->method('send')->willReturnCallback(
            static function (RequestInterface $request) use (&$events): Response {
                self::assertSame('https://eu.example.test/users', (string) $request->getUri());
                self::assertSame('Bearer token', $request->getHeaderLine('Authorization'));
                $events[] = 'http';
                static $attempt = 0;
                return ++$attempt === 1
                    ? new Response(429, ['Retry-After' => '0'])
                    : new Response(200, ['Content-Type' => 'application/json'], '{"city-name":"Madrid"}');
            }
        );
        $connector = new Connector(
            'https://api.example.test',
            http_errors: true,
            transport: $transport,
            auth: [new Bearer('token')],
            retries: 1,
            hooks: new Hooks(onRetry: static function (int $status, int $attempt, int $seconds) use (&$events): void {
                $events[] = [$status, $attempt, $seconds];
            }),
            middleware: [static function (RequestInterface $request) use (&$events): RequestInterface {
                self::assertFalse($request->hasHeader('Authorization'));
                $events[] = 'route';
                return $request->withUri($request->getUri()->withHost('eu.example.test'));
            }],
            allowed_origins: ['https://eu.example.test'],
        );

        $result = ExampleApi::call(Methods::GET, '/users', [200 => Address::class], connector: $connector);
        self::assertInstanceOf(Address::class, $result);
        self::assertSame('Madrid', $result->city);
        self::assertSame(['route', 'http', [429, 2, 0], 'http'], $events);
    }

    public function testConnectionsAreIsolatedAndInheritedByResources(): void
    {
        $other = new RecordingTransport();
        ExampleApi::connect(new Connector('https://api.example.test', headers: new Headers(['X-Client'=>'A']), transport: $this->http));
        OtherApi::connect(new Connector('https://other.example.test', headers: new Headers(['X-Client'=>'B']), transport: $other));
        ExampleApi::ping();
        OtherApi::ping();
        ChildApi::ping();
        self::assertCount(2, $this->http->requests);
        self::assertSame('api.example.test', $this->http->requests[1]->getUri()->getHost());
        self::assertSame('A', $this->http->requests[1]->getHeaderLine('X-Client'));
        self::assertSame('B', $other->requests[0]->getHeaderLine('X-Client'));
        self::assertCount(1, $other->requests);
        ExampleApi::connect($this->connector);
        ChildApi::ping();
        self::assertFalse($this->http->requests[2]->hasHeader('X-Client'));
        self::assertSame('other.example.test', $other->requests[0]->getUri()->getHost());
    }

    public function testExplicitConnectorWorksWithoutConfiguringAnSdk(): void
    {
        $sdk = new class {
            use ApiClient { call as public; }
        };
        ExampleApi::connect($this->connector);
        $sdk::call(Methods::GET, '/ping', [204 => null], connector: $this->connector);
        self::assertCount(1, $this->http->requests);

        $this->expectException(\LogicException::class);
        $sdk::call(Methods::GET, '/ping', [204 => null]);
    }

    public function testInterleavedCallsKeepTheirOwnCredentials(): void
    {
        $a = new Connector('https://api.example.test', transport: $this->http, auth: [new Bearer('account-a')]);
        $b = new Connector(
            'https://api.example.test',
            transport: $this->http,
            auth: [new Bearer('account-b')],
            middleware: [static function (RequestInterface $request): RequestInterface {
                \Fiber::suspend();
                return $request;
            }],
        );
        ExampleApi::connect($a);

        $task = new \Fiber(static fn() => ChildApi::ping($b));
        $task->start();
        ChildApi::ping();
        $task->resume();
        ExampleApi::ping();

        self::assertSame(['Bearer account-a', 'Bearer account-b', 'Bearer account-a'], array_map(
            static fn(RequestInterface $r) => $r->getHeaderLine('Authorization'),
            $this->http->requests,
        ));
    }

    #[TestWith([Methods::GET, Methods::HEAD, ''], 'GET to HEAD')]
    #[TestWith([Methods::HEAD, Methods::GET, '{"name":"Ana"}'], 'HEAD to GET')]
    public function testHydrationUsesTheMethodAfterMiddleware(Methods $original, Methods $sent, string $body): void
    {
        $this->http->reply = new Response(200, ['Content-Type' => 'application/json'], $body);
        $connector = new Connector('https://api.example.test', transport: $this->http, middleware: [
            static fn(RequestInterface $request) => $request->withMethod($sent->value),
        ]);

        $customer = ExampleApi::call($original, '/', [200 => Customer::class], connector: $connector);

        self::assertSame($sent->value, $this->http->requests[0]->getMethod());
        if ($sent === Methods::HEAD) {
            self::assertNull($customer);
        } else {
            self::assertInstanceOf(Customer::class, $customer);
            self::assertSame('Ana', $customer->name);
        }
    }

    public function testXmlResponseHydratesRepeatedRecordsAndNestedAliases(): void
    {
        $this->http->reply = new Response(200, ['Content-Type' => 'application/vnd.example+xml; charset=UTF-8'],
            '<customer><addresses><city-name>Ávila</city-name></addresses>'
            . '<addresses><city-name>Vigo</city-name></addresses></customer>');

        $customer = ExampleApi::call(Methods::GET, '/', [200 => Customer::class], connector: $this->connector);

        self::assertInstanceOf(Customer::class, $customer);
        self::assertSame('Ávila', $customer->addresses[0]->city);
        self::assertSame('Vigo', $customer->addresses[1]->city);
    }

    #[TestWith(['<name>A</name><name>B</name>'])]
    #[TestWith(['<name lang="es">Ana</name>'])]
    #[TestWith(['<x:name xmlns:x="urn:user">Ana</x:name>'])]
    #[TestWith(['<addresses><city-name>Vigo</city-name><unknown/></addresses>'])]
    #[TestWith(['<addresses><item/><other/></addresses>'])]
    #[TestWith(['<addresses><item/>mixed</addresses>'])]
    public function testUnmappedXmlPreservesTheHttpResponseAndCause(string $fields): void
    {
        $body = "<customer>$fields</customer>";
        $this->http->reply = new Response(200, ['Content-Type' => 'application/xml'], $body);
        try {
            ExampleApi::call(Methods::GET, '/', [200 => Customer::class], connector: $this->connector);
            self::fail('XML data was silently discarded.');
        } catch (ApiException $error) {
            self::assertInstanceOf(\UnexpectedValueException::class, $error->getPrevious());
            self::assertSame($this->http->reply, $error->response);
            self::assertSame($body, (string) $error->response->getBody());
        }
    }

    public function testJsonNullCannotReplaceAnExpectedDto(): void
    {
        $this->http->reply = new Response(200, ['Content-Type' => 'application/json'], 'null');
        $this->expectException(ApiException::class);
        ExampleApi::call(Methods::GET, '/', [200 => Customer::class], connector: $this->connector);
    }

    public function testBodylessResponsesNeverReachHydration(): void
    {
        foreach ([204,205,304] as $status) {
            $this->http->reply = new Response($status);
            self::assertNull(ExampleApi::call(Methods::GET, '/', [$status=>DTO::class], connector: $this->connector));
        }
        $this->http->reply = new Response(200, ['Content-Type'=>'application/json']);
        self::assertNull(ExampleApi::call(Methods::HEAD, '/', [200=>DTO::class], connector: $this->connector));
        $this->expectException(\UnexpectedValueException::class);
        ExampleApi::call(Methods::HEAD, '/', [204=>null], connector: $this->connector);
    }

    public function testTypedErrorsKeepResponseAndCause(): void
    {
        $client = new Connector('https://api.example.test', http_errors: true, transport: $this->http);
        $this->http->reply = new Response(422, ['Content-Type'=>'application/problem+json'], '{"name":"Ana"}');
        $error = ExampleApi::call(Methods::GET, '/', [422=>Customer::class], connector: $this->connector);
        self::assertInstanceOf(Customer::class, $error);
        self::assertSame('Ana', $error->name);
        $this->http->reply->getBody()->rewind();
        try {
            ExampleApi::call(Methods::GET, '/', [422=>Customer::class], connector: $client);
            self::fail('Expected HTTP error');
        } catch (ApiException $e) {
            self::assertSame($this->http->reply, $e->response);
            self::assertSame(422, $e->getCode());
            self::assertInstanceOf(Customer::class, $e->error);
            self::assertSame('Ana', $e->error->name);
        }
        $this->http->reply = new Response(200, ['Content-Type'=>'application/json'], '{"enabled":"false"}');
        try {
            ExampleApi::call(Methods::GET, '/', [200=>Result::class], connector: $client);
            self::fail('Expected a strict JSON boolean');
        } catch (ApiException $e) {
            self::assertInstanceOf(\TypeError::class, $e->getPrevious());
            self::assertSame(200, $e->response->getStatusCode());
        }
    }

    public function testEnumsInsidePropertiesAndCollections(): void
    {
        $data = (object) ['status'=>'active', 'history'=>['active'], 'enabled'=>false];
        $result = Result::hydrate($data);
        self::assertSame(Status::ACTIVE, $result->status);
        self::assertSame(Status::ACTIVE, $result->history[0]);
        self::assertEquals($data, $result->payload());

        $this->http->reply = new Response(200, ['Content-Type' => 'application/xml'],
            '<result><status>active</status><history>active</history><enabled>false</enabled></result>');
        self::assertEquals($result, ExampleApi::call(Methods::GET, '/', [200 => Result::class], connector: $this->connector));
    }

    public function testRawResponseAndUndeclaredStatusPreserveBody(): void
    {
        $this->http->reply = new Response(200, ['Content-Type'=>'application/pdf'], '%PDF');
        $raw = ExampleApi::call(Methods::GET, '/', [200=>ResponseInterface::class], connector: $this->connector);
        self::assertSame($this->http->reply, $raw);
        self::assertSame(0, $raw->getBody()->tell());
        $this->http->reply = new Response(500, ['Content-Type'=>'text/html'], '<p>Error</p>');
        try {
            ExampleApi::call(Methods::GET, '/', [200=>DTO::class], connector: $this->connector);
            self::fail('Undeclared error');
        } catch (ApiException $e) {
            self::assertSame('<p>Error</p>', (string) $e->response->getBody());
        }
    }
}
