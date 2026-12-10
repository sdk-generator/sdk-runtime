<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Tests;

use SDKGenerator\Runtime\ApiClient;
use SDKGenerator\Runtime\Configuration;
use SDKGenerator\Runtime\Transport\HttpResponse;
use SDKGenerator\Runtime\Transport\TransportInterface;
use PHPUnit\Framework\TestCase;

enum ParameterStatus: string { case Open = 'open'; case Closed = 'closed'; }
enum ParameterLevel: int { case Low = 1; case High = 2; }

final class EnumPath extends \SDKGenerator\Runtime\PathParams
{
    public ParameterStatus $state;
}
final class EnumQuery extends \SDKGenerator\Runtime\QueryParams
{
    protected const array SERIALIZATION = ['tags' => 'multi'];
    public ?ParameterStatus $status;
    public ?ParameterLevel $level;
    /** @var list<ParameterStatus> */
    public array $tags;
}
final class EnumHeaders extends \SDKGenerator\Runtime\Headers
{
    #[\SDKGenerator\Runtime\Wire('X-Status')]
    public ?ParameterStatus $xStatus;
}
final class EnumCookies extends \SDKGenerator\Runtime\CookieParams
{
    public ?ParameterLevel $mode;
}

/** A parameter typed as an enum travels as its backing value, wherever it goes. */
final class EnumParametersTest extends TestCase
{
    private const SPEC = ['method' => 'GET', 'path' => '/items/{state}', 'success' => [204], 'querySerialization' => ['tags' => 'multi']];

    /** @return array{object, list<array{string, string, array<string, string>}>} */
    private static function client(): array
    {
        $transport = new class implements TransportInterface {
            /** @var list<array{string, string, array<string, string>}> */
            public array $sent = [];
            public function send(string $method, string $url, array $headers, ?string $body): HttpResponse
            {
                $this->sent[] = [$method, $url, $headers];
                return new HttpResponse(204, '');
            }
        };
        $configuration = new Configuration();
        $configuration->baseUrl = 'https://api.example.test';
        $configuration->transport = $transport;
        $client = new class($configuration) extends ApiClient {
            /** @param array<string, mixed> $spec */
            public function call(array $spec, EnumPath $path, EnumQuery $query, EnumHeaders $headers, EnumCookies $cookies): mixed
            {
                return $this->executeInputs($spec, $path, query: $query, headers: $headers, cookies: $cookies);
            }
            /** @param array<string, mixed> $spec @param array<string, mixed> $path */
            public function callPath(array $spec, array $path): mixed
            {
                return $this->executeInputs($spec, $path);
            }
        };
        return [$client, $transport];
    }

    public function testEveryLocationAcceptsEnumCases(): void
    {
        [$client, $transport] = self::client();
        $path = new EnumPath();
        $path->state = ParameterStatus::Open;
        $query = new EnumQuery();
        $query->status = ParameterStatus::Closed;
        $query->level = ParameterLevel::High;
        $query->tags = [ParameterStatus::Open, ParameterStatus::Closed];
        $headers = new EnumHeaders();
        $headers->xStatus = ParameterStatus::Closed;
        $cookies = new EnumCookies();
        $cookies->mode = ParameterLevel::Low;

        $client->call(self::SPEC, $path, $query, $headers, $cookies);

        [$method, $url, $headers] = $transport->sent[0];
        self::assertSame('GET', $method);
        self::assertSame('https://api.example.test/items/open?status=closed&level=2&tags=open&tags=closed', $url);
        self::assertSame('closed', $headers['X-Status']);
        self::assertSame('mode=1', $headers['Cookie']);
    }

    public function testAPathArgumentMayBeAnEnumCase(): void
    {
        [$client, $transport] = self::client();
        $client->callPath(self::SPEC, ['state' => ParameterStatus::Closed]);
        self::assertSame('https://api.example.test/items/closed', $transport->sent[0][1]);
    }

    public function testPlainValuesStillWork(): void
    {
        [$client, $transport] = self::client();
        $client->callPath(self::SPEC, ['state' => 'plain']);
        self::assertSame('https://api.example.test/items/plain', $transport->sent[0][1]);
    }
}
