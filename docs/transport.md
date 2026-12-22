# Transport and streams

Configure [network policies and servers](usage.md#connections-and-accounts) on the connector. Redirects and retries are opt-in. The default retry policy permits bodyless GET, HEAD and OPTIONS. A rejected token can be invalidated without repeating a POST.

```php
use SDKClient\Transport\{Psr18Transport, Retry};
use SDKRuntime\Connector;

$connector = new Connector(
    'https://directory.example.com',
    transport: new Psr18Transport($psrClient),
    middleware: [new Retry(attempts: 2, networkErrors: true)],
);
```

The injected PSR-18 client controls buffering, timeouts and its own redirects. Configure it to leave redirects and retries to one layer. Native client certificates require the cURL transport. Use one connector per server and supply its own authentication configuration.

## Downloads

```php
// Inside a resource method
$response = self::call(\SDKClient\Methods::GET, '/export', [
    200 => \Psr\Http\Message\ResponseInterface::class,
], stream: true);

$body = $response->getBody();
try {
    \GuzzleHttp\Psr7\Utils::copyToStream($body, $destination);
} finally {
    $body->close();
}
```

The destination is a writable PSR-7 stream. Reading a live stream can still fail after receiving the headers. The caller owns cleanup. Use [response mappings](FORMATS.md) to consume records incrementally.
