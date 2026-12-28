# Working with SDK Runtime 5

[Quick start](../README.md) · [Guides](README.md) · [Changes](../CHANGELOG.md)

## Connections and accounts

Use the `SDKRuntime\ApiClient` trait once on the base class of **each SDK**. Resources extending that base share its default connector. Calling `connect()` replaces that default for all of those resources. For simultaneous accounts in a worker, pass `connector:` to the operation instead of repeatedly changing a shared default.

```php
use SDKClient\Authentication\Bearer;
use SDKClient\Authentication\OAuth2\ClientCredentials;
use SDKClient\Hooks;
use SDKClient\Transport\{Redirects, Retry};
use SDKRuntime\Connector;
use SDKRuntime\Request\UriParams;

$tokens = new ClientCredentials(
    tokenUrl: 'https://auth.example.com/token',
    clientId: $clientId,
    clientSecret: $clientSecret,
    renewBefore: 15,
);

DirectorySDK::connect(new Connector(
    base_uri: 'https://{region}.example.com/v1',
    variables: new UriParams(['region' => 'eu']),
    auth: [new Bearer($tokens)],
    middleware: [new Redirects(max: 5), new Retry(attempts: 3)],
    hooks: new Hooks(
        onRetry: static function (int $status, int $attempt, int $delay): void {
            error_log("HTTP $status. Attempt $attempt in $delay seconds.");
        },
    ),
    servers: ['files' => new Connector('https://files.example.com')],
));

$sandbox = new Connector('https://sandbox.example.com/v1');
$user = UsersApi::getById(1, connector: $sandbox);
```

Server variables are expanded at construction. Use a typed `UriParams` with a `Pattern` for constrained variables. Pass `server: 'files'` to `call()` to select the named connector. Its credentials, headers, hooks, middleware and transport are independent. Configure a separate token provider for a different account, scope or audience.

An operation can declare [alternative security schemes](authentication.md) using `requirements`. A call without explicit requirements or credentials inherits managed authentication. Pass `auth: []` for a public operation or supply a replacement list. This suppresses the default Authorization header. Other explicit headers, query fields and cookies are caller-controlled. Keep credentials in the authentication configuration and treat raw messages as sensitive.

Redirects and retries are opt-in. The example allows five redirects and two retries. By default Retry handles bodyless GET, HEAD and OPTIONS requests. It can replay once after a Bearer invalid-token challenge, and respects Retry-After for 429 or 503. A rejected token can be invalidated without repeating a write. SDK Client owns these decisions. Its built-in OAuth2 grant is Client Credentials. Implement `SDKClient\Authentication\OAuth2\TokenProvider` for another token lifecycle.

## Data on the wire

`DTO::hydrate()` reads a decoded object or a supported XML element. Public properties use native PHP types. Sending a DTO prepares its current values via `payload()`. The original object remains editable. In SDK Runtime 5, [extra JSON fields](validation.md#extra-response-fields) become editable properties and travel with the DTO when you send it. Use `payload()` explicitly when you need the wire representation outside an operation.

| Attribute in `SDKRuntime\Attributes` | Effect |
| --- | --- |
| `#[Wire('display-name')]` | Maps an external name in both directions. Duplicate names are rejected. |
| `#[Wire('object')]` on a public DTO constant | Emits a [fixed value](validation.md#fixed-fields-and-unions) that `#[Discriminator('object')]` can use to select a union member. |
| `#[Required]` | Requires a value when preparing the request. |
| `#[NullableField]` | Allows explicit null on a nullable DTO field, including a required field. Uninitialized fields are absent. Null request parameters are omitted. |
| `#[Length(min: 1, max: 80)]` | Limits the number of characters, collection entries or properties of a `stdClass`. |
| `#[Range(min: 1)]` | Checks numeric limits. |
| `#[Format('email')]`, `#[Pattern('^[A-Z]+$')]` | Check a supported format or a regular expression. |
| `#[Discriminator('kind', ['cat' => Cat::class, 'dog' => Dog::class])]` | Selects a DTO from the incoming discriminator for a union or its collection elements. |

See [request validation](validation.md) for directional fields, extra keys, multiples and collection sizes.

Declare the type of a list once. A top-level response can use the same class as a nested property.

```php
final class Users extends \TypedArray\TypedCollection
{
    protected User $type;
}

// Inside a resource method
$users = self::call(\SDKClient\Methods::GET, '/users', [200 => Users::class]);
```

`TypedCollection` emits a list. `TypedMap` emits an object even for an empty map or numeric keys. `TypedArray` keeps PHP's usual JSON shape. A query or URL-encoded form uses repeated names for scalar lists and bracketed keys for maps. Use a numeric-keyed `TypedMap` when the contract requires indexed fields such as `expand[0]` and `expand[1]`. See [tagged collections](validation.md#tagged-objects-in-a-collection) and [response formats](FORMATS.md). XML support uses SimpleXML. Ambiguous wrappers, duplicate map keys and unsupported XML structures can raise an exception.

## Request parameters

Extend `SDKRuntime\Request\Headers`, `QueryParams`, `UriParams` or `Cookies` to apply the same attributes. Header names are case-insensitive. An inherited value is converted to the declared type before validation. An explicit cookie replaces a default of the same name.

```php
final class LocationPath extends \SDKRuntime\Request\UriParams
{
    protected const array CSV = ['locationId'];
    public \TypedArray\IntegerArray $locationId;
}

$path = new LocationPath(['locationId' => new \TypedArray\IntegerArray([1, 2])]);
// With an API base ending in /api, /location/{locationId} becomes /api/location/1,2.
```

The CSV list uses wire names. Each item is escaped before joining. A collection in a scalar header, cookie or path needs an explicit representation. Unresolved templates and dot segments introduced by parameters fail before sending.

## Responses and errors

See [formats](FORMATS.md) for media-specific responses, native values and record streams. The runtime checks an exact status first, then the status family and finally `'default'`. For example, `[200 => User::class, 204 => null, '4XX' => Problem::class, 'default' => ResponseInterface::class]`. Use `Psr\Http\Message\ResponseInterface::class` with `stream: true` for a live download. The caller owns that stream.

Use `onResponse` to read the final PSR-7 headers before decoding, for example `PageHeaders::fromResponse($response)`. Declare only the scalar headers you need. Use the original response for repeated header lines. Leave the body unread for the decoder.

- `SDKRuntime\Models\ValidationException` identifies the model, field and failed request rule.
- `SDKRuntime\ApiException` carries the response for an unexpected status or invalid body. With `http_errors: true`, mapped HTTP errors also throw and expose the typed error through `$e->error`. Use `$e->logContext()` for a class and code summary.
- Transport failures come from SDK Client. A network failure has no HTTP status to map.

## Migrating from 4.x or 3.x

For 4.x, review how [extra response fields](validation.md#extra-response-fields) enter a subsequent request and move collection limits to [Length](validation.md#length).

Check the [migration guide](MIGRATING.md) for changes to authentication and parameter styles. Move imports from `SDKGenerator\Runtime` to `SDKRuntime`. Replace the old configuration and operation helpers with a connector and resource calls as shown in the [quick start](../README.md). Replace collection declarations using `$expected_type` with a native `$type`. Keep generated 3.x SDKs on their declared runtime. Choose an SDK built for 5.x when upgrading.
