# SDK Runtime 4 public API

[Quick start](../README.md) · [Usage and migration](usage.md)

The 4.x branch targets PHP 8.4 and later. Its API is under development. The snapshot records the current contract so that changes are visible during review. SDKs built against 3.x need a separate migration.

## Entry points

| Namespace | Types | Use |
| --- | --- | --- |
| `SDKRuntime` | `ApiClient`, `Connector` | Use the trait on an SDK base class. Configure its default connector with `connect()`. Resource methods call the protected static `call()` and may select another connector or server. |
| `SDKRuntime` | `ApiException` | Read the original HTTP response, the decoded error when available and the previous exception. |
| `SDKRuntime\Models` | `Model`, `DTO`, `Formats`, `ValidationException` | Hydrate a response with `DTO::hydrate()` or `DTO::collection()`. Prepare the current values with `payload()` or `Model::outgoing()`. Inspect a failed request rule using the exception's model, field and rule. |
| `SDKRuntime\Request` | `Parameters`, `Headers`, `QueryParams`, `UriParams`, `Cookies` | Extend the concrete parameter class for each location. `Headers::fromResponse()` reads declared headers. Override `CSV` in query and path classes for comma-separated parameters. `UriParams::resolve()` can also expand scope templates in its optional third argument by reference. `call()` passes a local copy. |

## Attributes

All runtime attributes live in `SDKRuntime\Attributes`.

- `Wire`, `Discriminator` and `AdditionalProperties` describe external names, [tagged choices](validation.md#tagged-objects-in-a-collection) and an explicit map for additional fields. Discriminator accepts an optional `whenMissing` class and nested selectors.
- `RequestOnly` and `ResponseOnly` select the direction in which a field travels.
- `Required`, `NullableField`, `Length`, `Range`, `Items`, `Pattern` and `Format` describe field constraints. `Schema` checks the prepared DTO as a whole.
- `Rule` marks recognized attributes. A custom property validator implements `Validator` and returns a rule name on failure or `null` on success.

The HTTP client, transport policies, media types and typed collections belong to SDK Client and Typed Array. Their APIs are maintained in those packages.

## Reviewing a contract change

The PHPUnit suite compares the runtime source against `tests/Fixtures/public-api.txt`. The snapshot records classes, interfaces, traits, enum values, declared public signatures, property types and method defaults. Parameter names matter because SDKs use named arguments. The protected extension points covered here are `ApiClient::call()`, the trait's `$connector` and the two `CSV` constants. Private members, other protected helpers, generated enum methods and declarations marked `@internal` are excluded.

Run from a development checkout with Composer dependencies installed.

```sh
php vendor/bin/phpunit --bootstrap vendor/autoload.php tests/PublicApiTest.php
php ci/api-snapshot.php
```

The second command prints the current contract. For an intentional change, run `php ci/api-snapshot.php --write`, inspect `git diff -- tests/Fixtures/public-api.txt` and document the new behavior in the usage guide and changelog. The fixture detects signature changes. Behavioral tests still cover the data sent and received.
