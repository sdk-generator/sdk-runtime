<?php
declare(strict_types=1);

namespace SDKRuntime;

use SDKClient\Authentication\Authentication;
use SDKClient\{CookieHeader, Methods};
use SDKRuntime\Attributes\Discriminator;
use SDKRuntime\Models\{DTO, Model};
use SDKRuntime\Request\{Cookies, Headers, QueryParams, UriParams};
use Psr\Http\Message\{ResponseInterface, StreamInterface};
use TypedArray\TypedArray;

/** Use once on each SDK's base class. Its resources share the default connector. */
trait ApiClient
{
    protected static Connector $connector;

    public static function connect(Connector $connector): void
    {
        static::$connector = $connector;
    }

    /**
     * @template T of object
     * @param array<int|string, class-string<T>|'string'|'mixed'|'array'|'int'|'float'|'bool'|Discriminator|array<string, string|Discriminator|null>|null> $responses
     * @param DTO|TypedArray|\stdClass|array<array-key, mixed>|string|int|float|bool|StreamInterface|null $body
     * @param list<array<string, list<string>>>|null $requirements Alternatives of named security schemes and scopes.
     * @param list<Authentication>|null $auth Inherit by default, pass [] for a public operation.
     * @param (\Closure(ResponseInterface): void)|null $onResponse Receives the final response before status checks and decoding.
     * @return ($stream is true ? mixed : ($responses is array<int|string, class-string<T>|null> ? T|null : mixed))
     */
    protected static function call(
        Methods $method,
        string $uri,
        array $responses,
        DTO|TypedArray|\stdClass|array|string|int|float|bool|StreamInterface|null $body = null,
        ?string $contentType = null,
        ?Headers $headers = null,
        ?QueryParams $query = null,
        ?UriParams $path = null,
        ?Cookies $cookies = null,
        ?array $auth = null,
        ?Connector $connector = null,
        bool $stream = false,
        ?\Closure $onResponse = null,
        string|int|null $server = null,
        ?array $requirements = null,
    ): mixed {
        $connector ??= static::$connector ?? throw new \LogicException('Call ' . static::class . '::connect() first.');
        if ($server !== null) {
            $connector = $connector->server($server);
        }
        if ($path !== null || str_contains($uri, '{')) {
            $uri = UriParams::resolve($uri, $path, $requirements);
        }

        // A contract path such as /users is relative to the selected API base path.
        if (str_starts_with($uri, '/') && !str_starts_with($uri, '//')) {
            $uri = '.' . $uri;
        }

        $values = [];
        if ($headers !== null) {
            $defaults = $connector->headers;
            // A typed fallback must not turn a suppressed default into an explicit header.
            if ($auth !== null || $requirements !== null) {
                unset($defaults['authorization']);
            }
            $values = $headers->toArray($defaults);
        }
        if ($cookies !== null && ($cookie = (string) $cookies) !== '') {
            $values = array_change_key_case($values);
            $existing = $values['cookie'] ?? $connector->headers['cookie'] ?? '';
            $values['cookie'] = CookieHeader::merge($existing, $cookie);
        }

        $reply = $connector->client->request(
            $method,
            $uri,
            body: $body === null || $body instanceof StreamInterface ? $body : Model::outgoing($body),
            content_type: $contentType,
            stream: $stream,
            headers: $values,
            query: $query === null ? [] : (string) $query,
            auth: $auth,
            requirements: $requirements,
        );

        if ($onResponse !== null) {
            try {
                $onResponse($reply->http);
                $source = $reply->getBody();
                if ($source->isSeekable() && $source->tell() !== 0) {
                    $source->rewind();
                }
            } catch (\Throwable $error) {
                $reply->getBody()->close();
                throw $error;
            }
        }
        $status = $reply->status();
        if (array_key_exists($status, $responses)) {
            $type = $responses[$status];
        } else {
            $range = intdiv($status, 100) . 'XX';
            $type = match (true) {
                array_key_exists($range, $responses) => $responses[$range],
                array_key_exists('default', $responses) => $responses['default'],
                default => throw new ApiException("Unexpected HTTP status $status", $reply->http),
            };
        }

        try {
            $value = ResponseDecoder::decode($reply, $type);
        } catch (\Throwable $cause) {
            throw new ApiException("Invalid response for HTTP $status", $reply->http, previous: $cause);
        }
        if ($connector->http_errors && $status >= 400) {
            throw new ApiException("HTTP error $status", $reply->http, $value === $reply->http ? null : $value);
        }
        return $value;
    }
}
