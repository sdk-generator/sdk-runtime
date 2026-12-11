# Public API and compatibility promise

> This guide covers the 3.x runtime and SDKs generated for it. For the published 2.1.0 API, see the [2.1.0 documentation](https://github.com/sdk-generator/sdk-runtime/tree/v2.1.0/docs).

From **1.0.0** this package follows [Semantic Versioning](https://semver.org/). This document defines what is covered. Anything not listed as stable is free to change in any release.

The promise is checked mechanically: `tests/Fixtures/public-api.txt` is a reflection snapshot of every public and protected member of the stable classes below, and `tests/PublicApiTest.php` fails when the code and the snapshot differ (see [Checking the API](#checking-the-api)).

## Supported platform

- PHP 8.4 and newer. Dropping a PHP version is a major change.
- Runtime dependencies keep their current major ranges (`guzzlehttp/guzzle ^7.9`, `guzzlehttp/psr7 ^1.9.1 || ^2.0`, `opis/json-schema ^2.6.1`, `psr/http-client ^1.0`, `psr/http-message ^1.1 || ^2.0`, `sdk-generator/typed-array ^1.5.0`). Widening a range is a minor change; narrowing or raising a major is a major change.

## Tier 1: stable public API

Application code and generated SDKs may rely on these classes: constructors, public methods and properties, and, for the extension classes, their protected members.

**Client and operations**

- `ApiClient`: `connect()`, `resource()`, `serverUrl()`, `lastResponse()`, and the protected `executeInputs()`, `executeOperation()`, `SECURITY_SCHEMES` and `SERVERS` for SDK authors. A client never changes after it is created: every option (middleware, retry and redirect policies, server choice) is set in `Configuration`.
- `Configuration`: the connection options an SDK `Configuration` extends.
- `Operation`: the operation metadata format (see [Operation metadata](#operation-metadata)); `RequestInput`: the values of one call, for `executeOperation()`.
- `ApiException`: `response`, `error`, `payload` and the previous exception. `InvalidResponseException`: `response` and the original failure as the previous exception.

**Models and collections** (extension points for generated code)

- `Model` owns typed fields and their rules (`REQUIRED_FIELDS`, `VALIDATION`). A property normally shares its wire name, including PHP property names such as `$class`, `$private` and `$empty`. A property with a different wire name carries a `Wire` attribute such as `#[Wire('X-Mode')]`. The runtime reads those attributes once per class. `DTO` adds everything JSON brings: hydration, readOnly and writeOnly fields, additional properties, discriminators, `MODEL_VALIDATION` and the JSON interfaces. `Param`, `PathParams`, `QueryParams`, `Headers` and `CookieParams` expose initialized parameters under their wire names through `toArray()`. `QueryParams` and `FormBody` also stringify through the existing serializers using generated metadata. `FormBody` accepts named values or an object containing values of the declared PHP types. `Omitted` provides `Omitted::Value`, which distinguishes an omitted argument from explicit null. `Clear` provides `Clear::Value`, the empty string an API takes to clear a field: a property typed `string|Clear` (or `AddressDTO|Clear`) sends `""` for it, reads `""` as it, and never checks the field's own rules against it.

- `DTO`, `Request` and `Response` support construction from JSON, explicit directional validation, serialization and additional properties. Additional properties use wire names. The protected constants include `VALIDATION` and `MODEL_VALIDATION`. See the [JSON and form examples](using-an-sdk.md#json-and-form-inputs).
- `Map`: constants `VALUE_TYPE`, `VALUE_NULLABLE`, `VALUE_VALIDATION`, `MAP_VALIDATION`.
- `AnyOf`, `OneOf`: constants `TYPES`, `SELECTOR`, `FALLBACK`, `BRANCH_SCHEMAS`, `SCHEMA_DEFINITIONS`, `DISCRIMINATOR_PROPERTY`, `DISCRIMINATOR_MAPPING`, and `fromValue()` / `matchedVariants()`.

**Security**

- `SecurityCredentials`, `BasicAuthCredentials`, `ClientCertificate`.
- `TokenProviderInterface`, `TokenStoreInterface`, `InMemoryTokenStore`, `OAuth2Token`, `OAuth2ClientCredentials`, `OAuth2Endpoints`, `OAuth2Client`, `OAuth2Options`.
- `OAuth2AuthorizationCode` (authorization code with PKCE), `OAuth2Password` and `ResourceOwner` (password grant), `OAuth2Implicit` (implicit grant), `OpenIdDiscovery`, `OpenIdConfiguration` and `DiscoveryOptions` (OpenID Connect discovery), `IdTokenValidator`, `IdToken`, `IdTokenOptions` and `IdTokenException` (ID token validation), `AuthorizationRequest`, `ScopeAwareTokenProvider`, `OAuth2Exception`, `InsufficientScopeException`, `ReauthorizationRequiredException`.

**Transport**

- `TransportInterface`, `HttpMiddlewareInterface` (interfaces you implement), `Psr18Transport` and its `Psr18Options`, `HttpResponse`.
- `RetryPolicy`, `RedirectPolicy`, `RedirectException`.
- `ResponseHeaders`, `ResponseInfo`.

**Streaming**

- `ServerSentEvent`: the value yielded by `text/event-stream` operations. `jsonl` and `json-seq` operations yield the declared item type.

### Operation metadata

Generated SDKs describe each operation as an array that `Operation::fromArray()` turns into an `Operation`. This format is part of the contract between a generated SDK and the runtime:

- Existing keys keep their name, type and meaning within a major version.
- New keys have defaults so an SDK generated for an earlier minor release works on later minor releases in that runtime major.
- Unknown keys are rejected, so an SDK that uses a newer key requires a runtime that knows it. Generated SDKs therefore require the compatible minor range of the runtime version that introduced the keys they use.

## Tier 2: generator contract

This contract covers helpers called by `sdk-generator` at build time and by generated SDKs at runtime. They are frozen within a major version for the generator and generated SDKs of the same major. Build-time helpers retain `@internal` to discourage application use. Helpers called by generated SDKs omit that tag so static analysis can validate cross-package calls.

- `ApiClient::executeInputs()` accepts separate operation inputs while reusing the existing transport and serializers.
- `Operation::allowsResponseBody()` and `Operation::DEFAULTS`
- `ServerUrl::normalize()`
- `CookieHeader::pair()`
- `Constraints::compileSchema()` and `Constraints::validate()`
- `FormatValidator::check()` and `FormatValidator::asserted()` (see [FORMATS.md](FORMATS.md))
- `DTO::assignMember()` and `DTO::assigning()`, which every generated model calls. They are not tagged `@internal`, because code outside the runtime (the generated SDK) calls them and static analysis (PHPStan) reports a call to an `@internal` member from another package.
- `Param::USES_WIRE_ATTRIBUTES` defaults to `true`. A generated subclass can declare `protected const bool USES_WIRE_ATTRIBUTES = false;` when its fields, including inherited fields, have no `#[Wire]` attributes. This lets `toArray()` use the initialized fields directly.

## Tier 3: internal

Except for the tier 2 generator contract above, everything tagged `@internal` is an implementation detail and may change or disappear in any release: `Hydrator`, `JsonHydrator`, `Serializer`, `SchemaValidator`, `QuerySerializer`, `ParameterStyles`, `ParameterValues`, `FormSerializer`, `MultipartSerializer`, `AdditionalPropertyStore`, everything in `Execution\*` (`RequestBuilder`, `ResponseDecoder`, `ServerSelection`…), `Discriminator`, `MediaType`, `SecurityApplier`, `AppliedSecurity`, `Pkce`, `OAuth2TokenEndpoint`, `CachedTokenProvider`, `StreamDecoder`, `FormatValidator` (generator contract, see above), plus individual members tagged `@internal` inside stable classes. Private members are never API.

## What counts as a breaking change

Major version (removal or incompatible change):

- Removing or renaming a stable class, method, property or constant, or changing its visibility to a narrower one.
- Changing a signature incompatibly: removing or reordering parameters, adding a required parameter, narrowing a parameter type or widening a return type.
- Adding an abstract method to a stable class or a method to a stable interface that applications implement (`TransportInterface`, `HttpMiddlewareInterface`, `TokenProviderInterface`, `TokenStoreInterface`). New capabilities arrive as new interfaces.
- Making a stable non-final class `final`.
- Changing the type of exception a documented failure raises.
- Rejecting input that was valid under the documented rules, or changing the bytes sent on the wire for an unchanged request in a way servers can observe, except to fix a bug against the OpenAPI/HTTP rules.

Minor version (backward compatible):

- New classes, methods, constants, optional parameters (appended last) and operation metadata keys.
- New opt-in behavior, such as `RetryPolicy`; defaults stay unchanged.

Patch version: bug fixes and stricter conformance to the specifications that do not reject previously valid input.

Messages of exceptions, `__debugInfo()` output and the order of unordered collections are not covered.

## Deprecation

A feature is deprecated with a `@deprecated` tag naming the version and the replacement, and an entry in [CHANGELOG.md](../CHANGELOG.md). It stays for at least one minor version and is removed only in the next major.

## Checking the API

- `tests/PublicApiTest.php` compares the code with `tests/Fixtures/public-api.txt` and checks that every stable class is named in this document.
- The snapshot lists members declared in a stable class or inherited from an `@internal` base (such as `CachedTokenProvider`, whose public methods belong to the providers that extend it); protected members of final classes are not listed because nobody can reach them. After an intentional change, regenerate the snapshot with `php ci/api-snapshot.php > tests/Fixtures/public-api.txt`, review the diff, and record the change in the CHANGELOG. A removed or incompatible line means a major version.


### Separate input serialization

`RequestInput` accepts either legacy query/header arrays or typed `QueryParams`/`Headers` and an optional `CookieParams`. `ApiClient` delegates input and URL preparation to the existing builders. `QueryParams::__toString()` emits the query string; `toQueryString()` additionally accepts security overrides. `Headers::toArray()` emits the PSR-7 map of string values (`__toString()` is its textual header-block view). `CookieParams::__toString()` emits the Cookie field value; cookie conflict handling remains shared with authentication.

`DTO::toJsonForRequest()` emits JSON bytes with request-direction fields. The neutral `__toString()` behavior is preserved. For a referenced schema reused by form or multipart operations, the existing operation codecs adapt its Model fields without adding form or multipart methods to DTO. `FormBody::__toString()` supplies its form body. These methods serialize already-built models. Native bodies can also carry operation rules, which the runtime checks before sending. [Operation metadata](operation-metadata.md#request) Construction and property assignment keep their automatic checks in `Model`.

Construction, assignment and output timing, including empty DTOs and constructor tradeoffs: [input lifecycle and examples](https://github.com/sdk-generator/sdk-generator/blob/4ebf851ac5ac9efe8520183b4ec167cc45647168/docs/INPUT_LIFECYCLE.md).
