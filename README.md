# SDK Runtime

[![PHP package CI](https://github.com/sdk-generator/sdk-runtime/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/sdk-generator/sdk-runtime/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

**The engine for typed PHP API clients, from an OpenAPI file or by hand.** Transport, authentication (API key, basic, bearer, OAuth2 with automatic renewal, OpenID Connect with ID-token validation, mutual TLS), typed models validated where you assign, errors, retries, redirects, streaming and timeouts live here, written and tested once; an SDK holds only what is specific to its API. It is the base of every SDK made by [sdk-generator](https://github.com/sdk-generator/sdk-generator), which reads OpenAPI 3.x, Swagger 2.0, RAML, Postman collections and browser HAR captures, and you can [write your own client on it](docs/writing-an-sdk-by-hand.md) for an API that has no specification. PHP 8.4+.

Everything the generator and this runtime do, on one page: **[Everything it can do](https://github.com/sdk-generator/sdk-generator/blob/main/docs/CAPABILITIES.md)**.

A client holds its own transport and credentials, and nothing is shared between clients.

## Why use it

December 11, 2026 measurements compared the corrected candidate with OpenAPI Generator 7.26 on PHP 8.4. The four measured contracts contain 195 operations. Warm call times are medians from 36 paired blocks with identical mocked responses.

| | Corrected candidate | OpenAPI Generator 7.26 |
| --- | ---: | ---: |
| PokeAPI, one Pokémon (350 KB of JSON), time per call | **3.692 ms** | 6.941 ms |
| PokeAPI, peak PHP memory in that scenario | **9,782 KiB** | 14,396 KiB |
| Wikimedia, top pages, time per call | **923.8 µs** | 1,647.8 µs |
| met.no, compact forecast, time per call | **597.5 µs** | 1,613.0 µs |
| Casafari, types / location, time per call | **121.0** / 53.8 µs | 142.0 / **49.2 µs** |
| Casafari, everything installed | **3.76 MB** | 6.28 MB |

And less to write: OAuth2 tokens are fetched and renewed for you, models are plain typed properties (no getters and setters), and retries, redirects, timeouts and proxies are one `Configuration`.

Installation size and call time depend on the workload. For met.no, the candidate installed 2.86 MB and OpenAPI Generator installed 1.88 MB. Multiple SDKs in one project share the runtime. Compared with the published project SDKs, the candidate took 5.9% longer for the warm Pokémon call and 10.6% longer for Casafari's types call. Wikimedia client setup and first article-history call took 7.0% longer. [Benchmarks and trade-offs](docs/why.md) · [Commercial report and raw data](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11/REPORT.md)

On the small `accounts` and `orders` contracts, client construction plus the first call took **1.30× and 1.37×** as long as OpenAPI Generator's, respectively, in both OPcache modes. [Small API startup](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11/REPORT.md#small-api-startup)

In the 2026-12-11 Stripe replay, the corrected candidate took **7.3–11.2% less time per warm call** for a list of 50 customers across three series than the SDK generated with the published sdk-generator 3.0.0, sdk-runtime 2.1.0 and typed-array 1.4.1. Both SDKs processed the same response over mocked HTTP. [Stripe profile and paired measurements](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11/REPORT.md#stripe)

A separate run on the 612-operation Stripe contract measured **4.24 ms** to construct the candidate client and retrieve one customer without OPcache, compared with **87.71 ms** for OpenAPI Generator 7.26. Installed packages occupied **13.83 MB** and **68.83 MB**, respectively. [Commercial benchmark](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11/REPORT.md)

## In thirty seconds

```php
use Acme\Accounts\{Configuration, Users};
use Acme\Accounts\DTOs\NewUser;

Users::configure(new Configuration());   // an SDK generated from the API's specification

$new = new NewUser();
$new->name = 'Ada';

$user = Users::post($new);               // typed, validated model
echo $user->id;
```

## Documentation

| I want to… | Read |
| --- | --- |
| See what it costs and what it saves, measured | [Why this runtime](docs/why.md) |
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
| Upgrade from 1.x (namespace `Dmorenof\SdkRuntime`) | [Migrating](docs/MIGRATING.md) |

The full index, with a one-minute model of how the pieces fit, is [docs/README.md](docs/README.md). Notes on features as they were introduced in versions 0.4 to 0.31 are kept in [docs/archive](docs/archive/0.x-release-notes.md).

## Compatibility

From 1.0.0 the package follows Semantic Versioning. Since 2.0.0 the namespace is `SDKGenerator\Runtime` (1.x used `Dmorenof\SdkRuntime`); how to upgrade is in [docs/MIGRATING.md](docs/MIGRATING.md). What is stable, what is internal and what counts as a breaking change is defined in [docs/PUBLIC_API.md](docs/PUBLIC_API.md).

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
