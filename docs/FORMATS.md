# Request and response formats

SDK Client encodes the request using the operation's `contentType` or the configured default. A PSR-7 body stream already contains the bytes to send. Set the media type explicitly when sending one. Use multipart for uploaded files.

Passing `body: null` omits the body. To send a literal JSON null, pass `body: \GuzzleHttp\Psr7\Utils::streamFor('null')` with `contentType: ContentType::JSON`. Enable `ext-simplexml` to build or read XML objects. Install `symfony/yaml` to use YAML.

An operation can declare different PHP results for each representation. The response header determines decoding independently of the request.

```php
use Psr\Http\Message\ResponseInterface;
use SDKClient\{ContentType, Methods};

// Inside a resource method
return self::call(Methods::POST, '/invoices', [
    200 => ['application/pdf' => ResponseInterface::class, 'application/json' => Invoice::class],
    422 => Problem::class,
], body: $order, contentType: ContentType::XML, stream: true);
```

For a status with several representations, declare the fallback for a missing header first. Exact types take precedence over a suffix pattern such as `application/*+json`, then a type wildcard, then `*/*`. With a single DTO target and no media header the runtime assumes JSON. Bodyless responses yield `null` unless the selected type is `ResponseInterface::class`. For example, a HEAD request with `[200 => ['application/pdf' => ResponseInterface::class]]` lets you read the PDF headers without downloading the document. An unmatched type on a bodyless reply returns `null`.

Some endpoints return a single JSON object for one ID and an array for several IDs under the same status and media type. Supply both targets in the status map.

```php
$responses = [200 => ['object' => Product::class, 'array' => Products::class]];
```

The runtime selects the target from the decoded value. An empty array yields an empty collection. A scalar fails decoding for this contract.

Use `'int'`, `'float'`, `'bool'`, `'array'`, `'string'` or `'mixed'` for native values. A string target preserves the bytes of a text, CSV or XML response. JSON strings are decoded. XML DTOs use SimpleXML. Circular references and arbitrary mixed XML content have no general DTO mapping.

A DTO target for CSV, NDJSON or JSON sequences returns a generator of hydrated records. For server-sent events with JSON data the event retains its original `data` and exposes the typed value in `item`. Use `'mixed'` for raw event objects. The first malformed record can raise an exception during `foreach`, after the operation has returned. Handle errors around the loop too. See [downloads](transport.md#downloads).
