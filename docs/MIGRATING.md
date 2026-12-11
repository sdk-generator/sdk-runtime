# Migrating to runtime 3.x

Regenerate with the SDK generator compatible with runtime 3.x, or install an SDK version that declares runtime 3.x. See the [2.1.0 documentation](https://github.com/sdk-generator/sdk-runtime/tree/v2.1.0/docs) for the previous API.

## Models and wire names

Models no longer carry maps between PHP and wire names. A property is called like its field (`$object`, `$private`, `$empty` instead of `$object_`, `$private_`, `$empty_`), and the few whose wire name cannot be a PHP identifier say it with an attribute.

| Before | Now |
| --- | --- |
| `protected const array PROPERTY_MAP = ['display-name' => 'displayName'];` and `WIRE_PROPERTY_MAP` | `#[\SDKGenerator\Runtime\Wire('display-name')]` on `public string $displayName;` |
| `public string $object_;` (and `PROPERTY_MAP = ['object' => 'object_']`) | `public string $object;` |
| `OPERATION_FIELDS` on query, header, cookie and path classes | Nothing: each class holds one location, and its properties are its parameters |
| Path parameters in a `DTO` built from an object: `new ById((object) ['account' => 'acct_1', 'id' => 'ba_1'])` | A `PathParams` class with named arguments, like the query ones: `new ById(account: 'acct_1', id: 'ba_1')` |
| `Model` held JSON concerns (readOnly/writeOnly, additional properties, discriminator, `MODEL_VALIDATION`) | `Model` holds typed fields and their rules; `DTO` holds what JSON brings. `FormBody` and the parameter classes extend `Model` and serialize themselves. Pass values of the declared PHP types to form constructors, such as a backed enum or a typed collection |

After regenerating, rename properties whose suffix the generator removed, such as `$model->private_` to `$model->private`, and pass named arguments to path groups. Replace `PROPERTY_MAP` and `WIRE_PROPERTY_MAP` with `Wire` attributes in hand-written classes. See the [path and model examples](using-an-sdk.md).

## Executing operations

`ApiClient` runs an operation one way: each place a value travels is its own argument. The combined inputs (`GetParams`, `PostParams`, `Requests`, a `DTO` with `OPERATION_FIELDS` holding query, headers and the body together) are gone, and so is the generator's `--legacy-inputs`.

| Before | Now |
| --- | --- |
| `$this->executeArguments($op, path: ['id' => $id], parameters: $params)` | `$this->executeInputs($op, path: ['id' => $id], query: $query, headers: $headers, cookies: $cookies)` |
| `$this->executeBody($op, $body, path: [...], parameters: $params)` | `$this->executeInputs($op, path: [...], body: $body, query: $query, headers: $headers)` |
| `$users->getById(7, new GetParams\Users\ById((object) ['verbose' => true, 'X-Trace' => 'a']))` | `$users->getById(7, new Params\Query\Users\ById\Get(verbose: true), new Headers\Users\ById\Get(XTrace: 'a'))` |
| `'errors' => [404 => Problem::class]` in the operation metadata | `'errorResponses' => [404 => ['type' => Problem::class]]` |
| `Operation::$errors`, `Operation::errorTypeFor()` | `Operation::$errorResponses` |
| `ApiClient::executeArguments()`, `ApiClient::executeBody()`, `InputBuilder::build()`, `RequestParameters::withCookies()` | `ApiClient::executeInputs()` (or `executeOperation()` with a `RequestInput`) |

An error status without an entry in `errorResponses` is still an `ApiException`, with `$error` null. What to do: regenerate the SDK, and in your code pass the query, headers and cookies as their own objects (see [Sending data](sending-data.md)). A hand-written client replaces `executeArguments`/`executeBody` with `executeInputs`.

## Collections

The runtime no longer has its own `SDKGenerator\Runtime\TypedArray`. Collections extend the [typed-array](https://github.com/sdk-generator/typed-array) library directly (`^1.5.0`), which now checks the rules the runtime used to add.

| Before | Now |
| --- | --- |
| `extends \SDKGenerator\Runtime\TypedArray` | `extends \TypedArray\TypedArray` (or `\TypedArray\StringArray`, `IntegerArray`...) |
| `protected const array ITEM_VALIDATION = ['maxLength' => 50];` | `protected array $item_rules = ['maxLength' => 50];` |
| `protected const array COLLECTION_VALIDATION = ['uniqueItems' => true];` | `protected array $array_rules = ['uniqueItems' => true];` |
| A broken rule surfaced when the collection was validated (`UnexpectedValueException`) | It is refused on the write itself (`\TypedArray\RuleViolation`, a `ValueError`) |
| `(string) $collection` gave its JSON | It gives the class name, as in the library; use `json_encode($collection)` |

Response collections are hydrated without schema-rule checks. `$list->validateContents()` checks the collection on demand. `$model->validateForResponse()` checks the model and its nested collections. Subsequent writes to those collections enforce their rules.

# Migrating from 1.x to 2.0.0

2.0.0 only renames the namespace: `Dmorenof\SdkRuntime` is now `SDKGenerator\Runtime`. Class names, their sub-namespaces (`Security`, `Transport`, `Execution`, `Streaming`), signatures and behavior are unchanged, and the package is still `sdk-generator/sdk-runtime`. There is no alias for the old namespace.

1. Require the new major version: `composer require sdk-generator/sdk-runtime:^2.0`.
2. Update each generated SDK to its release that requires `^2.0.0` (every SDK of the [sdk-generator organization](https://github.com/sdk-generator) has one, published on 2026-12-04), or regenerate your own SDKs with sdk-generator 2.0.0. An SDK generated with sdk-generator 1.x extends `Dmorenof\SdkRuntime\...` and does not load with runtime 2.0.0.
3. Replace the namespace in your own code:

```bash
grep -rl 'Dmorenof\\SdkRuntime' src tests | xargs sed -i 's/Dmorenof\\SdkRuntime/SDKGenerator\\Runtime/g'
```

| 1.x | 2.0.0 |
| --- | --- |
| `Dmorenof\SdkRuntime\Configuration` | `SDKGenerator\Runtime\Configuration` |
| `Dmorenof\SdkRuntime\ApiException` | `SDKGenerator\Runtime\ApiException` |
| `Dmorenof\SdkRuntime\Security\SecurityCredentials` | `SDKGenerator\Runtime\Security\SecurityCredentials` |
| `Dmorenof\SdkRuntime\Transport\RetryPolicy` | `SDKGenerator\Runtime\Transport\RetryPolicy` |

A string that names a class (`'Dmorenof\\SdkRuntime\\DTO'` in a configuration file, a `class_exists()` call) needs the same change.

# Migrating from 1.0.0 to 1.1.0

This release changes how a client is created and configured and how OAuth2 providers are built. The HTTP behavior, models, validation and error types are unchanged. Regenerate generated SDKs with the matching sdk-generator.

## Creating and configuring a client

| 1.0.0 | 1.1.0 |
| --- | --- |
| `Client::connect($url)` | unchanged |
| `Client::connect($url, $http, $headers, $credentials, $transport, $overrides)` | set the same names on a `Configuration`, then `Client::connect($configuration)` |
| `$client->withMiddleware($m)` | `$configuration->middleware = [$m]` |
| `$client->withRetryPolicy($p)` | `$configuration->retryPolicy = $p` |
| `$client->withRedirectPolicy($p)` | `$configuration->redirectPolicy = $p` |
| `$client->useServer('sandbox')` | `$configuration->server = 'sandbox'` |
| `$client->withServerVariables([...])` | `$configuration->serverVariables = [...]` |

```php
// 1.0.0
$client = Client::connect('https://api.example.com', $http, securityCredentials: $credentials)
    ->withRetryPolicy(new RetryPolicy());

// next release
$config = new Configuration();
$config->baseUrl = 'https://api.example.com';
$config->httpClient = $http;
$config->securityCredentials = $credentials;
$config->retryPolicy = new RetryPolicy();
$client = Client::connect($config);
```

A client now takes a snapshot of its configuration: changing the object afterwards changes nothing. To switch region or turn retries off, connect another client. With the generated static facade, `Users::configure($config)` works as before.

`middleware`, `retryPolicy` and `redirectPolicy` need the default PSR-18 transport: combining them with a custom `transport` throws `LogicException` when you connect.

## OAuth2

```php
// 1.0.0
new OAuth2ClientCredentials($tokenUrl, $id, $secret, $http, scopes: ['read'], credentialsInBody: true);

// next release
new OAuth2ClientCredentials(
    new OAuth2Endpoints($tokenUrl),
    new OAuth2Client($id, $secret, secretInBody: true),
    new OAuth2Options(scopes: ['read'], http: $http),
);
```

For the authorization code flow, `authorizationUrl` and `issuer` go in `OAuth2Endpoints`, `redirectUri` in `OAuth2Client`, and `store`, `subject`, `leeway`, `clock` in `OAuth2Options`. The `requestLifetime` option is gone (fixed at 10 minutes). See [Authentication](authentication.md).

## Errors

`ApiException` is built as `new ApiException($response, $operation, $payload, $previous)`, and `ApiException::fromResponse()` no longer exists. Catching `ApiException` and reading `$response`, `$payload` and `$error` is unchanged.

## Writing a transport or a generator

- `new Psr18Transport($client, new Psr18Options(...))` replaces `new Psr18Transport($client, $headers, $retryPolicy, $sleeper, $redirectPolicy)`, and `setRetryPolicy()`, `setRedirectPolicy()` and `addMiddleware()` are gone: everything is passed in `Psr18Options`. `sendResponse(RequestInterface $request, bool $stream = false)` replaces the method/URL/headers/body form.
- `Operation` is built only with `Operation::fromArray($spec)`.
- `executeArguments`, `executeBody` and `executeOperation` have new signatures: [Operation metadata](operation-metadata.md#executing).
