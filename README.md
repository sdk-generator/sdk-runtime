# SDK Runtime

[![PHP package CI](https://github.com/sdk-generator/sdk-runtime/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/sdk-generator/sdk-runtime/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

**Build your next PHP API client with the common work already done.** sdk-runtime is a standalone library for PHP 8.4+. Hand-written and generated clients use the same tested code for HTTP requests, authentication, and response handling. Each client defines its own operations and data types.

Install sdk-runtime directly to [write a client by hand](docs/writing-an-sdk-by-hand.md). For contract-based development, the separate sdk-generator tool produces a Composer package with direct dependencies on sdk-runtime and typed-array. Run the generator to create or regenerate the package. Install the generated SDK in your application and Composer resolves its dependencies. [sdk-generator](https://github.com/sdk-generator/sdk-generator) · [typed-array](https://github.com/sdk-generator/typed-array)

> This guide covers the 3.x runtime and SDKs generated for it. For the published 2.1.0 API, see the [2.1.0 documentation](https://github.com/sdk-generator/sdk-runtime/tree/v2.1.0/docs).

## One runtime to call them all

Configure clients for different APIs the same way and give each connection its own server, credentials, timeouts, and retry policy. The example below runs Redsys in its test environment alongside a Mollie client with its own timeout.

```php
use SDKGenerator\Runtime\Configuration;

$redsysConfig = new Configuration();
$redsysConfig->baseUrl = \Redsys\Client::serverUrl('test');
$redsysConfig->timeout = 5;
$redsys = \Redsys\Client::connect($redsysConfig);

$mollieConfig = new Configuration();
$mollieConfig->baseUrl = 'https://api.mollie.com/v2';
$mollieConfig->timeout = 15;
$mollie = \MollieSDK\Client::connect($mollieConfig);
```

When the SDKs require a compatible version, Composer installs the runtime once. It reuses prepared operation metadata on repeated calls. JSON responses can be hydrated into typed PHP objects ready to use.

## In thirty seconds

```sh
composer require sdk-generator/sdk-runtime
```

Write an API client by declaring its operations and models. Follow the generated SDK guide when you already have a package for the API. [Write a client by hand](docs/writing-an-sdk-by-hand.md) · [Use a generated SDK](docs/getting-started.md)

## Documentation

| I want to… | Read |
| --- | --- |
| Understand what clients share and what that saves | [Why this runtime](docs/why.md) |
| Make my first call | [Getting started](docs/getting-started.md) |
| Work with models, parameters and errors | [Using an SDK](docs/using-an-sdk.md) |
| Pass parameters, upload files, send cookies | [Sending data](docs/sending-data.md) |
| Authenticate (API key, bearer, basic, OAuth2) | [Authentication](docs/authentication.md) |
| Set timeouts, retries, redirects, proxies, servers | [Transport and servers](docs/transport.md) |
| Read headers, files, streams and error bodies | [Responses](docs/responses.md) |
| Understand validation and formats | [Validation](docs/validation.md) |
| Write a client for an API with no specification | [Writing an API client by hand](docs/writing-an-sdk-by-hand.md) |
| Write or change a generator | [Operation metadata](docs/operation-metadata.md) |
| Look up a class | [API reference](docs/api-reference.md) |
| Know what may change between versions | [Public API and versioning](docs/PUBLIC_API.md) |
| Upgrade an SDK or a hand-written client | [Migrating](docs/MIGRATING.md) |

The full index, with a one-minute model of how the pieces fit, is [docs/README.md](docs/README.md). Notes on features as they were introduced in versions 0.4 to 0.31 are kept in [docs/archive](docs/archive/0.x-release-notes.md).

## Compatibility

From 1.0.0 the package follows Semantic Versioning. Since 2.0.0 the namespace is `SDKGenerator\Runtime` (1.x used `Dmorenof\SdkRuntime`); how to upgrade is in [docs/MIGRATING.md](docs/MIGRATING.md). What is stable, what is internal and what counts as a breaking change is defined in [docs/PUBLIC_API.md](docs/PUBLIC_API.md).

The runtime uses Guzzle 7.19.1+ (7.x) and `guzzlehttp/psr7` 2.13.8+ (2.x). See [transport dependencies](docs/transport.md#http-dependencies) for updating existing installations.

## Development

Use PHP 8.4+ and Composer 2:

```sh
composer install
bash ci/run-tests.sh
```

Source code belongs in `src/` under `SDKGenerator\Runtime\`; tests belong in `tests/`.

## GitHub Flow

Develop on a branch and open a PR. A version is published only when its work is finished and proven and the owner confirms (changing `VERSION` on `main` publishes); versions are not published piecemeal. See [AGENTS.md](AGENTS.md), [CONTRIBUTING.md](CONTRIBUTING.md) and [RELEASING.md](RELEASING.md).

## License

MIT; see [LICENSE](LICENSE).
