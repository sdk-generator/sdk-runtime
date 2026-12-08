<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Tests;

use PHPUnit\Framework\TestCase;
use SDKGenerator\Runtime\ApiClient;
use SDKGenerator\Runtime\CookieParams;
use SDKGenerator\Runtime\DTO;
use SDKGenerator\Runtime\Headers;
use SDKGenerator\Runtime\QueryParams;
use SDKGenerator\Runtime\Transport\HttpResponse;
use SDKGenerator\Runtime\Transport\TransportInterface;

trait CountsInputValidation
{
    private int $validationChecks = 0;

    public function validateLevel(string $mode): void
    {
        ++$this->validationChecks;
        parent::validateLevel($mode);
    }

    public function validationChecks(): int { return $this->validationChecks; }
}

final class InputSendValidationTest extends TestCase
{
    public function testSendingOnlySerializesModelsAlreadyCheckedAtConstructionAndAssignment(): void
    {
        $body = new class((object) ['name' => 'Ana']) extends DTO {
            use CountsInputValidation;
            public const array REQUIRED_FIELDS = ['name'];
            protected const array VALIDATION = ['name' => ['minLength' => 1]];
            public string $name {
                set { $this->assigning('name', $value); $this->name = $value; }
            }
        };
        $query = new class(20) extends QueryParams {
            use CountsInputValidation;
            public const array OPERATION_FIELDS = ['query' => ['limit' => 'limit']];
            protected const array VALIDATION = ['limit' => ['minimum' => 1]];
            public int $limit {
                set { $this->assigning('limit', $value); $this->limit = $value; }
            }
            public function __construct(int $limit) { $this->limit = $limit; $this->validateLevel('request'); }
        };
        $headers = new class extends Headers {
            use CountsInputValidation;
            public const array OPERATION_FIELDS = ['header' => ['X-Trace' => 'trace']];
            public string $trace = 'first';
            public function __construct() { $this->validateLevel('request'); }
        };
        $cookies = new class extends CookieParams {
            use CountsInputValidation;
            public const array OPERATION_FIELDS = ['cookie' => ['session' => 'session']];
            public string $session = 'sid';
            public function __construct() { $this->validateLevel('request'); }
        };
        $transport = new class implements TransportInterface {
            public array $calls = [];
            public function send(string $method, string $url, array $headers, ?string $body): HttpResponse
            {
                $this->calls[] = compact('method', 'url', 'headers', 'body');
                return new HttpResponse(204, '');
            }
        };
        $config = new \SDKGenerator\Runtime\Configuration();
        $config->baseUrl = 'https://example.test';
        $config->transport = $transport;
        $client = new class($config) extends ApiClient {
            public function sendModels(DTO $body, QueryParams $query, Headers $headers, CookieParams $cookies): void
            {
                $this->executeInputs(['method' => 'POST', 'path' => '/users', 'success' => [204]], body: $body, query: $query, headers: $headers, cookies: $cookies);
            }
        };
        self::assertSame([1, 1, 1, 1], array_map(static fn ($model): int => $model->validationChecks(), [$body, $query, $headers, $cookies]));
        $client->sendModels($body, $query, $headers, $cookies);
        $body->name = 'Bob';
        $query->limit = 10;
        $headers->trace = 'second';
        $cookies->session = 'other';
        $client->sendModels($body, $query, $headers, $cookies);
        self::assertSame([1, 1, 1, 1], array_map(static fn ($model): int => $model->validationChecks(), [$body, $query, $headers, $cookies]));
        self::assertSame('https://example.test/users?limit=10', $transport->calls[1]['url']);
        self::assertSame('{"name":"Bob"}', $transport->calls[1]['body']);
        self::assertSame('second', $transport->calls[1]['headers']['X-Trace']);
        self::assertSame('session=other', $transport->calls[1]['headers']['Cookie']);
        foreach (['body', 'query'] as $model) {
            try {
                if ($model === 'body') { $body->name = ''; } else { $query->limit = 0; }
                self::fail('An invalid assignment must be refused immediately.');
            } catch (\UnexpectedValueException) {
                self::assertCount(2, $transport->calls);
            }
        }
    }
}
