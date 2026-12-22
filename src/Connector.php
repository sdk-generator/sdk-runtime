<?php
declare(strict_types=1);

namespace SDKRuntime;

use Psr\Http\Message\{RequestInterface, UriInterface};
use SDKClient\Authentication\{Authentication, Security};
use SDKClient\{Client, Hooks};
use SDKClient\Transport\{ResponseMiddleware, Transport};
use SDKRuntime\Request\{Headers, UriParams};

final readonly class Connector implements \JsonSerializable
{
    public Client $client;

    /** @var array<string, string> Effective defaults for typed operation headers. */
    public array $headers;

    /** Each server owns its URL, authentication and transport settings. */
    public function server(string|int $name): self
    {
        return $this->servers[$name] ?? throw new \InvalidArgumentException("Unknown server: $name");
    }

    /** @return array{http_errors: bool} */
    public function __debugInfo(): array
    {
        return ['http_errors' => $this->http_errors];
    }

    /** @return array{http_errors: bool} */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    /**
     * @param list<Authentication> $auth
     * @param list<ResponseMiddleware|(callable(RequestInterface): RequestInterface)> $middleware
     * @param list<string|UriInterface> $allowed_origins
     * @param array<array-key, self> $servers
     */
    public function __construct(
        string $base_uri,
        public bool $http_errors = false,
        ?Headers $headers = null,
        ?Transport $transport = null,
        float $timeout = 30,
        float $connect_timeout = 10,
        ?string $content_type = null,
        array $auth = [],
        int $retries = 0,
        ?Hooks $hooks = null,
        array $middleware = [],
        array $allowed_origins = [],
        private array $servers = [],
        ?UriParams $variables = null,
        ?Security $security = null,
    ) {
        if ($variables !== null || str_contains($base_uri, '{')) {
            $base_uri = UriParams::resolve($base_uri, $variables);
        }
        // Treat the server path as a directory, even when the spec omits its trailing slash.
        $end = strcspn($base_uri, '?#');
        if ($end > 0 && $base_uri[$end - 1] !== '/') {
            $base_uri = substr_replace($base_uri, '/', $end, 0);
        }
        $this->headers = $headers === null ? [] : array_change_key_case($headers->toArray());
        $this->client = new Client(
            $base_uri,
            content_type: $content_type,
            headers: $this->headers,
            transport: $transport,
            timeout: $timeout,
            connect_timeout: $connect_timeout,
            auth: $auth,
            retries: $retries,
            hooks: $hooks,
            middleware: $middleware,
            allowed_origins: $allowed_origins,
            security: $security,
        );
    }
}
