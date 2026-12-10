<?php
declare(strict_types=1);
namespace SDKGenerator\Runtime\Tests;

use SDKGenerator\Runtime\ApiClient;
use SDKGenerator\Runtime\ApiException;
use SDKGenerator\Runtime\Operation;
use SDKGenerator\Runtime\Tests\Fixtures\User;
use SDKGenerator\Runtime\Tests\Fixtures\Address;
use SDKGenerator\Runtime\Tests\Fixtures\FakeTransport;
use SDKGenerator\Runtime\Transport\HttpResponse;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class ResponseSelectionTest extends TestCase {
    public function testExactRangeAndDefaultPrecedenceIncludesEmptyDeclarations(): void {
        $operation = Operation::fromArray(['method' => 'GET', 'path' => '/', 'success' => ['2XX', 'default'],
            'errorResponses' => [400 => ['type' => null, 'schemaNullable' => false], '4XX' => ['type' => User::class, 'schemaNullable' => false], 'default' => ['type' => Address::class, 'schemaNullable' => false]],
            'responseTypes' => [204 => ['type' => null, 'schemaNullable' => false], '2XX' => ['type' => User::class, 'schemaNullable' => false], 'default' => ['type' => Address::class, 'schemaNullable' => false]]]);
        self::assertNull($operation->errorResponseFor(400)['type'] ?? null);
        self::assertSame(User::class, $operation->errorResponseFor(404)['type'] ?? null);
        self::assertSame(Address::class, $operation->errorResponseFor(500)['type'] ?? null);
        self::assertNull($operation->responseTypeFor(204)['type']);
        self::assertSame(User::class, $operation->responseTypeFor(299)['type']);
        self::assertSame(Address::class, $operation->responseTypeFor(500)['type']);
        foreach ([200, 204, 299] as $status) { self::assertTrue($operation->succeeded($status)); }
        foreach ([199, 300, 400, 500] as $status) { self::assertFalse($operation->succeeded($status)); }
    }
    public function testMixedResponseSelectionPreservesBinaryStreamsAndErrorFallbackInBothTransports(): void {
        foreach ([false, true] as $psr) {
            foreach ([200 => '{"name":"Ada"}', 201 => "\x00\xffbinary", 204 => '', 299 => '{"name":"last"}', 400 => '', 404 => '{"name":"missing"}', 500 => '{"city":"Madrid"}'] as $status => $body) {
                $response = new Response($status, ['X-Test' => 'preserved'], $body);
                $http = new class($response) implements ClientInterface {
                    public function __construct(private ResponseInterface $response) {}
                    public function sendRequest(RequestInterface $request): ResponseInterface {
                        TestCase::assertSame('application/json, application/octet-stream', $request->getHeaderLine('Accept'));
                        return $this->response;
                    }
                };
                $client = new class(\SDKGenerator\Runtime\Tests\Support\Cfg::make('https://example.test', httpClient: $http, transport: $psr ? null : new FakeTransport(new HttpResponse($status, $body, ['X-Test' => 'preserved'])))) extends ApiClient {
                    public function fetch(): mixed {
                        return $this->executeOperation(['method' => 'GET', 'path' => '/', 'success' => ['2XX'],
                            'responseTypes' => [201 => ['type' => ResponseInterface::class, 'schemaNullable' => false], 204 => ['type' => null, 'schemaNullable' => false], '2XX' => ['type' => User::class, 'schemaNullable' => false]],
                            'errorResponses' => [400 => ['type' => null, 'schemaNullable' => false], '4XX' => ['type' => User::class, 'schemaNullable' => false], 'default' => ['type' => Address::class, 'schemaNullable' => false]]]);
                    }
                };
                if ($status >= 400) {
                    try { $client->fetch(); self::fail('Error status returned as success.'); }
                    catch (ApiException $error) {
                        self::assertSame($status, $error->getCode()); self::assertSame($body, $error->response->body);
                        if ($status === 400) { self::assertNull($error->error); self::assertNull($error->getPrevious()); }
                        else { self::assertInstanceOf($status === 404 ? User::class : Address::class, $error->error); }
                    }
                    continue;
                }
                $result = $client->fetch();
                if ($status === 201) {
                    self::assertInstanceOf(ResponseInterface::class, $result);
                    self::assertSame(0, $result->getBody()->tell()); self::assertSame($body, (string) $result->getBody());
                    self::assertSame('preserved', $result->getHeaderLine('X-Test'));
                    if ($psr) { self::assertSame($response, $result); }
                } elseif ($status === 204) { self::assertNull($result); }
                else { self::assertInstanceOf(User::class, $result); }
            }
        }
    }
}
