<?php
declare(strict_types=1);

namespace SDKRuntime\Tests;

use GuzzleHttp\Psr7\{Response, Utils};
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\{RequestInterface, ResponseInterface};
use SDKClient\{ContentType, Methods};
use SDKClient\Transport\Transport;
use SDKRuntime\{ApiClient, ApiException, Connector};
use SDKRuntime\Attributes\{Required, Wire};
use SDKRuntime\Models\{DTO, ValidationException};
use SDKRuntime\Request\{Cookies, Headers};
use TypedArray\{IntegerArray, TypedCollection, TypedMap};

final class Parcel extends DTO
{
    #[Required, Wire('parcel-id')]
    public string $id;
}

final class ParcelList extends TypedCollection
{
    protected Parcel $type;
}

final class ParcelMap extends TypedMap
{
    protected Parcel $type;
}

final class PageHeaders extends Headers
{
    #[Wire('X-Total')]
    public int $total;
}

final class OperationsTest extends TestCase
{
    use ApiClient;

    private const string BASE = 'https://api.example.test';

    private function replying(ResponseInterface $reply, bool $errors = false): Connector
    {
        $transport = $this->createStub(Transport::class);
        $transport->method('send')->willReturn($reply);
        return new Connector(self::BASE, http_errors: $errors, transport: $transport);
    }

    public function testOperationCookiesReplaceOnlyMatchingConnectorCookies(): void
    {
        $transport = $this->createMock(Transport::class);
        $transport->expects(self::once())->method('send')->willReturnCallback(
            static function (RequestInterface $request): Response {
                self::assertSame(
                    ['Account=other; session=a=b; account=two; theme=dark%20blue'],
                    $request->getHeader('Cookie'),
                );
                return new Response(204);
            },
        );
        $connector = new Connector(
            self::BASE,
            headers: new Headers(['Cookie' => 'account=one; Account=other; session=a=b; theme=light']),
            transport: $transport,
        );
        self::call(
            Methods::GET, '/', [204 => null],
            cookies: new Cookies(['account' => 'two', 'theme' => 'dark blue']),
            connector: $connector,
        );
    }

    public function testRootCollectionAndHeadersComeFromTheSameResponse(): void
    {
        $reply = new Response(200, ['Content-Type' => ContentType::JSON, 'x-total' => '42'], '[{"parcel-id":"A"}]');
        $totals = [];
        $parcels = self::call(
            Methods::GET, '/parcels', [200 => ParcelList::class], connector: $this->replying($reply),
            onResponse: static function (ResponseInterface $http) use (&$totals): void {
                $totals[] = PageHeaders::fromResponse($http)->total;
            },
        );

        self::assertInstanceOf(ParcelList::class, $parcels);
        self::assertInstanceOf(Parcel::class, $parcels[0]);
        self::assertSame('A', $parcels[0]->id);
        self::assertSame([42], $totals);
    }

    public function testRootMapSurvivesHydrationAndResend(): void
    {
        $json = '{"0":{"parcel-id":"B"}}';
        $reply = new Response(200, ['Content-Type' => ContentType::JSON], $json);
        $map = self::call(Methods::GET, '/', ['2XX' => ParcelMap::class], connector: $this->replying($reply));
        self::assertInstanceOf(ParcelMap::class, $map);
        self::assertInstanceOf(Parcel::class, $map[0]);
        self::assertSame('B', $map[0]->id);

        $transport = $this->createMock(Transport::class);
        $transport->expects(self::once())->method('send')->willReturnCallback(
            static function (RequestInterface $request) use ($json): Response {
                self::assertSame($json, (string) $request->getBody());
                return new Response(204);
            },
        );
        self::call(Methods::POST, '/', [204 => null], $map, connector: new Connector(self::BASE, transport: $transport));
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testInvalidNestedRequestsNeverReachTheTransportOrCallback(bool $typed): void
    {
        $transport = $this->createMock(Transport::class);
        $transport->expects(self::never())->method('send');
        $items = [new Parcel()];
        $this->expectException(ValidationException::class);
        self::call(
            Methods::POST, '/', [204 => null], $typed ? new ParcelList($items) : $items,
            connector: new Connector(self::BASE, transport: $transport),
            onResponse: static fn() => self::fail('Unexpected HTTP response'),
        );
    }

    public function testExactAndRangeNullDoNotFallThrough(): void
    {
        $reply = new Response(422, ['Content-Type' => ContentType::JSON], 'not json');
        $connector = $this->replying($reply);
        self::assertNull(self::call(Methods::GET, '/', [422 => null, '4XX' => Parcel::class], connector: $connector));
        self::assertNull(self::call(Methods::GET, '/', ['4XX' => null, 'default' => Parcel::class], connector: $connector));
        self::assertSame(0, $reply->getBody()->tell());
    }

    public function testRangeWinsOverDefaultAndKeepsTheTypedArrayType(): void
    {
        $reply = new Response(422, ['Content-Type' => ContentType::JSON], '[1,2]');
        $value = self::call(
            Methods::GET, '/', ['default' => Parcel::class, '4XX' => IntegerArray::class],
            connector: $this->replying($reply),
        );
        self::assertInstanceOf(IntegerArray::class, $value);
        self::assertSame([1, 2], (array) $value);
    }

    public function testDefaultTypedErrorKeepsDataOutOfDiagnostics(): void
    {
        $reply = new Response(409, [
            'Content-Type' => ContentType::JSON, 'Set-Cookie' => 'sid=private-cookie',
        ], '[{"parcel-id":"private-id"}]');
        $statuses = [];
        try {
            self::call(
                Methods::POST, '/', ['default' => ParcelList::class], connector: $this->replying($reply, true),
                onResponse: static function (ResponseInterface $http) use (&$statuses): void {
                    $statuses[] = $http->getStatusCode();
                },
            );
            self::fail('Expected HTTP error');
        } catch (ApiException $error) {
            self::assertSame([409], $statuses);
            self::assertSame($reply, $error->response);
            self::assertInstanceOf(ParcelList::class, $error->error);
            self::assertSame('private-id', $error->error[0]->id);
            self::assertSame(['type' => ApiException::class, 'code' => 409], $error->logContext());
            self::assertSame(json_encode($error->logContext()), json_encode($error, JSON_THROW_ON_ERROR));
            self::assertStringNotContainsString('private-', print_r($error, true));
        }
    }

    public function testRawStreamsPassThroughWithoutReadingEitherBody(): void
    {
        $upload = Utils::streamFor("\x00\x01");
        $reply = new Response(200, ['Content-Type' => 'application/pdf'], '%PDF');
        $transport = $this->createMock(Transport::class);
        $transport->expects(self::once())->method('send')->willReturnCallback(
            static function (RequestInterface $request, bool $stream) use ($upload, $reply): Response {
                self::assertTrue($stream);
                self::assertSame($upload, $request->getBody());
                self::assertSame(0, $upload->tell());
                return $reply;
            },
        );
        $result = self::call(
            Methods::POST, '/', [200 => ResponseInterface::class], $upload, ContentType::BINARY,
            connector: new Connector(self::BASE, transport: $transport), stream: true,
        );
        self::assertSame($reply, $result);
        self::assertSame(0, $reply->getBody()->tell());
    }
}
