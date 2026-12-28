<?php
declare(strict_types=1);

namespace SDKRuntime\Tests;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use SDKClient\{ContentType, Methods};
use SDKClient\Authentication\{ApiKey, Bearer, Security};
use SDKClient\Authentication\OAuth2\ScopeAwareTokenProvider;
use SDKClient\Transport\Transport;
use SDKRuntime\{ApiClient, Connector};
use SDKRuntime\Attributes\{Range, Required, Wire};
use SDKRuntime\Models\ValidationException;
use SDKRuntime\Request\{Cookies, Headers, QueryParams, UriParams};
use TypedArray\{IntegerArray, StringArray, TypedMap};

enum AccessLevel: int
{
    case Member = 1;
}

final class TypedHeaders extends Headers
{
    #[Required] public string $tenant;
    #[Wire('X-Minutes'), Range(min: 1)] public ?int $minutes;
    public bool $enabled;
    public float $rate;
    public AccessLevel $level;
    public int|float $amount;
    public int|string $code;
    /** @var list<string> */
    public array $items;
    public object $metadata;
}

final class ParametersTest extends TestCase
{
    use ApiClient;

    public function testRequiredHeaderWithoutAliasIsCaseInsensitive(): void
    {
        $headers = new TypedHeaders(['TENANT' => 'Acme', 'X-MINUTES' => 3]);
        self::assertSame('Acme', $headers->tenant);
        self::assertSame('3', $headers->getHeader('x-minutes'));
        self::assertSame(['tenant' => 'Acme', 'X-Minutes' => '3'], $headers->toArray(['X-Minutes' => 'bad']));
    }

    public function testInheritedHeadersUseDeclaredTypesWithoutChangingTheOperation(): void
    {
        $headers = new TypedHeaders();
        $defaults = ['Tenant' => 'Acme', 'X-Minutes' => '2', 'Enabled' => '0', 'other' => 'unused'];
        self::assertSame(['tenant' => 'Acme', 'X-Minutes' => '2', 'enabled' => 'false'], $headers->toArray($defaults));
        self::assertFalse(isset($headers->tenant));
        self::assertFalse(isset($headers->minutes));
        self::assertSame([], get_object_vars($headers));
    }

    #[TestWith(['5m', 'type'])]
    #[TestWith(['0', 'minValue'])]
    public function testInvalidInheritedHeaderFails(string $minutes, string $reason): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage("minutes failed $reason validation");
        (new TypedHeaders(['tenant' => 'Acme']))->toArray(['x-minutes' => $minutes]);
    }

    #[TestWith(['amount', '5m'])]
    #[TestWith(['items', '[]'])]
    #[TestWith(['metadata', '{}'])]
    public function testInvalidInheritedHeaderCannotBypassItsDeclaredType(string $name, string $value): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage("$name failed type validation");
        (new TypedHeaders(['tenant' => 'Acme']))->toArray([$name => $value]);
    }

    public function testUnionHeadersPreserveNativeValuesAndStrings(): void
    {
        $defaults = ['amount' => '2.50', 'code' => '0012'];
        $headers = new TypedHeaders(['tenant' => 'Acme']);
        self::assertSame(['tenant' => 'Acme', 'amount' => '2.5', 'code' => '0012'], $headers->toArray($defaults));
        self::assertSame(2.5, TypedHeaders::fromResponse(new Response(200, $defaults))->amount);
        self::assertSame(4, TypedHeaders::fromResponse(new Response(200, ['amount' => '4']))->amount);
    }

    public function testResponseHeadersReadOnlyDeclaredFieldsAndDeferValidation(): void
    {
        $response = new Response(200, [
            'X-Minutes' => '0', 'Enabled' => 'true', 'Rate' => '1.5', 'Level' => '1',
            'Set-Cookie' => ['a=1', 'b=2'],
        ]);
        $headers = TypedHeaders::fromResponse($response);
        self::assertSame(0, $headers->minutes);
        self::assertTrue($headers->enabled);
        self::assertSame(1.5, $headers->rate);
        self::assertSame(AccessLevel::Member, $headers->level);
        self::assertNull($headers->getHeader('Set-Cookie'));
        self::assertCount(2, $response->getHeader('Set-Cookie'));
    }

    public function testRepeatedScalarHeaderIsNotSilentlyTruncated(): void
    {
        $this->expectException(ValidationException::class);
        TypedHeaders::fromResponse(new Response(200, ['X-Minutes' => ['1', '2']]));
    }

    public function testADeclaredExtraCanCoexistWithUndeclaredParameters(): void
    {
        $query = new class(['extra' => 'abc', 'other' => 3]) extends QueryParams {
            public ?string $extra = null;
        };
        self::assertSame('abc', $query->extra);
        self::assertSame(['extra' => 'abc', 'other' => 3], (array) $query);
        self::assertSame(['extra' => 'abc', 'other' => 3], $query->toArray());
        self::assertSame(['extra' => 'abc'], (new QueryParams(['extra' => 'abc']))->toArray());
    }

    public function testOnlyPublicFieldsAreIncludedInQueryAndHeaders(): void
    {
        $query = new class(['q' => 'text']) extends QueryParams {
            private string $secret = 'omitted';

            public function secret(): string
            {
                return $this->secret;
            }
        };
        $headers = new class(['X-Trace' => '1']) extends Headers {
            protected string $internal = 'omitted';
        };

        self::assertSame('omitted', $query->secret());
        self::assertSame(['q' => 'text'], $query->toArray());
        self::assertNull($query->getQueryParam('secret'));
        self::assertSame(['X-Trace' => '1'], $headers->toArray());
        self::assertNull($headers->getHeader('internal'));
    }

    public function testPublicExtraKeepsNativeTypeChecks(): void
    {
        $this->expectException(\TypeError::class);
        new class(['extra' => '5']) extends QueryParams {
            public int $extra;
        };
    }

    /** @param 'header'|'cookie'|'path' $target */
    #[TestWith(['header'])]
    #[TestWith(['cookie'])]
    #[TestWith(['path'])]
    public function testUnspecifiedCollectionEncodingNeverSendsAClassName(string $target): void
    {
        $values = ['ids' => new IntegerArray([3, 5])];
        $this->expectException(\UnexpectedValueException::class);
        match ($target) {
            'header' => (new Headers($values))->toArray(),
            'cookie' => (string) new Cookies($values),
            'path' => (new UriParams($values))->updateUri('/location/{ids}'),
        };
    }

    public function testQueryCsvAndIndexedParametersReachTheTransportWithoutAnotherEncodingPass(): void
    {
        $expand = new class(['a,b', 'x y']) extends TypedMap { protected string $type; };
        $query = new class(['symbols' => new StringArray(['EUR', 'AUD']), 'expand' => $expand]) extends QueryParams {
            protected const array CSV = ['symbols'];
            #[Wire('symbols')] public StringArray $currencies;
        };
        $transport = $this->createMock(Transport::class);
        $transport->expects(self::once())->method('send')->willReturnCallback(
            static function (RequestInterface $request): Response {
                self::assertSame(
                    'base=1&symbols=EUR,AUD&expand%5B0%5D=a%2Cb&expand%5B1%5D=x%20y&key=a%2Bb',
                    $request->getUri()->getQuery(),
                );
                self::assertSame(
                    'expand%5B0%5D=a%2Cb&expand%5B1%5D=x+y&filter%5Blist%5D%5B0%5D=a%2Cb&filter%5Blist%5D%5B1%5D=x+y',
                    (string) $request->getBody(),
                );
                return new Response(204);
            },
        );
        $api = new Connector('https://api.example.test/', transport: $transport, auth: [ApiKey::query('key', 'a+b')]);
        self::call(
            Methods::POST, '/list?base=1', [204 => null], query: $query, connector: $api,
            body: ['expand' => $expand, 'filter' => ['list' => $expand]], contentType: ContentType::FORM,
        );
    }

    public function testCsvUsesWireNamesAndEncodesEachValueIndependently(): void
    {
        $path = new class(['ids' => new IntegerArray([1, 2]), 'tags' => ['a,b', 'B/C']]) extends UriParams {
            protected const array CSV = ['locationId', 'tags'];
            #[Wire('locationId')] public IntegerArray $ids;
        };
        self::assertSame('/location/1,2/a%2Cb,B%2FC', $path->updateUri('/location/{locationId}/{tags}'));
    }

    #[TestWith(['/users/{id}/profile', '..'])]
    #[TestWith(['{id}/profile', '.'])]
    #[TestWith(['../users/{id}?query', '..'])]
    #[TestWith(['/users/.{id}', '.'])]
    #[TestWith(['/users/{id}.', ''])]
    public function testInterpolatingADotSegmentFails(string $path, string $id): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new UriParams(['id' => $id]))->updateUri($path);
    }

    public function testScopeValuesAreIndependentOfUriEncoding(): void
    {
        $tokens = new class implements ScopeAwareTokenProvider {
            public function accessToken(): string { return 'sample'; }
            public function grantedScopes(): array { return ['read:shop/eu:west%2F', 'fixed%20scope']; }
            public function invalidate(?string $rejected = null): bool { return false; }
        };
        $transport = $this->createMock(Transport::class);
        $transport->expects(self::once())->method('send')->willReturnCallback(static function (RequestInterface $request): Response {
            self::assertSame('/shop%2Feu/in-store/key=west%252F', $request->getUri()->getPath());
            self::assertSame('Bearer sample', $request->getHeaderLine('Authorization'));
            return new Response(204);
        });
        $connector = new Connector('https://api.example.test', transport: $transport,
            security: new Security(['oauth' => new Bearer($tokens)]));
        $path = new class(['projectKey' => 'shop/eu', 'storeKey' => 'west%2F']) extends UriParams {
            #[Wire('projectKey')] public string $project;
            public string $storeKey;
        };
        $call = static fn () => self::call(Methods::GET, '/{projectKey}/in-store/key={storeKey}', [204 => null],
            path: $path, connector: $connector, requirements: [
                ['oauth' => ["write:{$path->project}"]],
                ['oauth' => ["read:{$path->project}:{$path->storeKey}", 'fixed%20scope']],
            ]);
        $call();
        $path->project = 'other';
        $this->expectException(\InvalidArgumentException::class);
        $call();
    }

    public function testResolveUsesTheSameParametersForServerAndPathTemplates(): void
    {
        $params = new UriParams(['region' => 'eu', 'name' => 'a/b']);
        self::assertSame('https://eu.example.test/a%2Fb', UriParams::resolve('https://{region}.example.test/{name}', $params));
        self::assertSame('/static', UriParams::resolve('/static'));
        $this->expectException(\InvalidArgumentException::class);
        UriParams::resolve('/{missing}', $params);
    }

    public function testResolveRejectsTemplatesWithNoParametersProvided(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        UriParams::resolve('https://{region}.example.test');
    }

    public function testAnEmptyPathValueCannotTurnARelativeRouteIntoAnAuthority(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new UriParams(['tenant' => '']))->updateUri('/{tenant}/example.test/users');
    }

    public function testLiteralRelativeSegmentsAndDotsInFilenamesArePreserved(): void
    {
        $path = new UriParams(['name' => 'a.b', 'extension' => '.']);
        self::assertSame('.././a.b/item.?q=.', $path->updateUri('.././{name}/item{extension}?q={extension}'));
    }
}
