<?php
declare(strict_types=1);

namespace SDKRuntime\Tests;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\{RequestInterface, ResponseInterface};
use SDKClient\Authentication\Bearer;
use SDKClient\{Hooks, Methods};
use SDKClient\Transport\{Redirects, Retry, Transport};
use SDKRuntime\{ApiClient, Connector};
use SDKRuntime\Attributes\{Pattern, Required};
use SDKRuntime\Models\DTO;
use SDKRuntime\Request\{Headers, UriParams};
use TypedArray\TypedMap;

final class ConnectorTest extends TestCase
{
    use ApiClient;

    public function testServerSelectionIsLocalToTheOperation(): void
    {
        $transport = $this->createMock(Transport::class);
        $requests = [];
        $transport->expects(self::exactly(4))->method('send')->willReturnCallback(
            static function (RequestInterface $request) use (&$requests): Response {
                $requests[] = [(string) $request->getUri(), $request->getHeaderLine('Authorization')];
                return new Response(204);
            },
        );
        $vars = new class(['region'=>'eu']) extends UriParams {
            #[Required, Pattern('^(eu|us)$')]
            public string $region;
        };
        $files = new Connector('https://{region}.files.example.test/v1/', transport: $transport,
            auth: [new Bearer('files')], variables: $vars);
        $api = new Connector('https://api.example.test/', transport: $transport,
            auth: [new Bearer('api')], servers: ['files'=>$files, 2=>$files]);
        $vars->region = 'us';

        self::call(Methods::GET, 'one', [204=>null], connector: $api);
        self::call(Methods::GET, 'two', [204=>null], connector: $api, server: 'files');
        self::call(Methods::GET, 'three', [204=>null], connector: $api, server: 2, auth: []);
        self::call(Methods::GET, 'four', [204=>null], connector: $api);

        self::assertSame([
            ['https://api.example.test/one', 'Bearer api'],
            ['https://eu.files.example.test/v1/two', 'Bearer files'],
            ['https://eu.files.example.test/v1/three', ''],
            ['https://api.example.test/four', 'Bearer api'],
        ], $requests);
        $this->expectException(\InvalidArgumentException::class);
        self::call(Methods::GET, 'absent', [204=>null], connector: $api, server: 'unknown');
    }

    #[\PHPUnit\Framework\Attributes\TestWith(['https://api.example.test/api', '/location/{ids}'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['https://api.example.test/api/', 'location/{ids}'])]
    public function testOperationKeepsTheBasePath(string $base, string $uri): void
    {
        $transport = $this->createMock(Transport::class);
        $transport->expects(self::once())->method('send')->willReturnCallback(
            static function (RequestInterface $request): Response {
                self::assertSame('https://api.example.test/api/location/1,2', (string) $request->getUri());
                return new Response(204);
            },
        );
        $ids = new class(['ids' => [1, 2]]) extends UriParams {
            protected const array CSV = ['ids'];
        };
        self::call(Methods::GET, $uri, [204 => null], path: $ids, connector: new Connector($base, transport: $transport));
    }

    public function testMissingServerVariableFailsDuringSetup(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Connector('https://{region}.example.test/');
    }

    public function testManagedAndExplicitCredentialsStayOutOfDiagnostics(): void
    {
        $api = new Connector('https://api.example.test',
            headers: new Headers(['Authorization'=>'Bearer test-secret', 'Cookie'=>'session=test-secret']),
            servers: ['one'=>new Connector('https://files.example.test', auth: [new Bearer('test-secret')])],
        );
        self::assertStringNotContainsString('test-secret', print_r($api, true));
        self::assertStringNotContainsString('test-secret', json_encode($api, JSON_THROW_ON_ERROR));
        self::assertSame('Bearer test-secret', $api->headers['authorization']);
    }

    public function testOnlyFinalResponseIsDecodedAfterRedirectAndRetry(): void
    {
        $http = $this->createMock(Transport::class);
        $http->expects(self::exactly(3))->method('send')->willReturn(
            new Response(302, ['Location'=>'/next'], 'ignored'),
            new Response(503, ['Retry-After'=>'0'], 'ignored'),
            new Response(200, ['Content-Type'=>'application/json'], '{}'),
        );
        $events = [];
        $log = static function (...$args) use (&$events): void { $events[] = $args; };
        $api = new Connector('https://api.example.test', http_errors: true, transport: $http,
            middleware: [new Redirects(max: 1), new Retry(attempts: 2)],
            hooks: new Hooks(onRedirect: $log, onRetry: $log),
        );
        $data = self::call(Methods::GET, '/', [200=>DTO::class], connector: $api,
            onResponse: static function (ResponseInterface $response) use ($log) { $log($response->getStatusCode()); });
        self::assertInstanceOf(DTO::class, $data);
        self::assertSame([[302, 2, 'GET'], [503, 3, 0], [200]], $events);
    }

    public function testMapKeepsItsKeysInBothQueryAndForm(): void
    {
        $labels = new class(['color'=>'dark red']) extends TypedMap { protected string $type; };
        $body = new class extends DTO { public TypedMap $filters; };
        $body->filters = $labels;
        $server = $this->createMock(Transport::class);
        $server->expects(self::once())->method('send')->willReturnCallback(
            static function (RequestInterface $request): Response {
                self::assertSame('filters%5Bcolor%5D=dark%20red', $request->getUri()->getQuery());
                self::assertSame('filters%5Bcolor%5D=dark+red', (string) $request->getBody());
                return new Response(204);
            },
        );
        $api = new Connector('https://api.example.test', transport: $server);
        self::call(Methods::POST, '/', [204=>null], body: $body, contentType: \SDKClient\ContentType::FORM,
            query: new \SDKRuntime\Request\QueryParams(['filters'=>$labels]), connector: $api);
    }
}
