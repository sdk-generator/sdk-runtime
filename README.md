# SDK Runtime

[![PHP package CI](https://github.com/sdk-generator/sdk-runtime/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/sdk-generator/sdk-runtime/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

**The engine for typed PHP API clients, from an OpenAPI file or by hand.** Transport, authentication (API key, basic, bearer, OAuth2 with automatic renewal, OpenID Connect with ID-token validation, mutual TLS), typed models validated where you assign, errors, retries, redirects, streaming and timeouts live here, written and tested once; an SDK holds only what is specific to its API. It is the base of every SDK made by [sdk-generator](https://github.com/sdk-generator/sdk-generator), which reads OpenAPI 3.x, Swagger 2.0, RAML, Postman collections and browser HAR captures, and you can [write your own client on it](docs/writing-an-sdk-by-hand.md) for an API that has no specification. PHP 8.4+.

Everything the generator and this runtime do, on one page: **[Everything it can do](https://github.com/sdk-generator/sdk-generator/blob/main/docs/CAPABILITIES.md)**.

An explicit client holds its own transport and credentials.

> This guide covers the 3.x runtime and SDKs generated for it. For the published 2.1.0 API, see the [2.1.0 documentation](https://github.com/sdk-generator/sdk-runtime/tree/v2.1.0/docs).

## Why use it

The December 11 replay compared the updated candidate with OpenAPI Generator 7.26 on PHP 8.4. The candidate generated all 195 operations in the four contracts. Warm call times are medians from 32 paired blocks with identical mocked responses. [Integrated replay](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11-regression-followup/REPORT.md#integrated-replay)

| | Updated candidate | OpenAPI Generator 7.26 |
| --- | ---: | ---: |
| PokeAPI, one Pokémon (350 KB of JSON), time per call | **2.479 ms** | 6.452 ms |
| PokeAPI, peak PHP memory in that scenario | **9,772 KiB** | 14,403 KiB |
| Wikimedia, top pages, time per call | **862.75 µs** | 1,563.0 µs |
| met.no, compact forecast, time per call | **614.85 µs** | 1,630.2 µs |
| Casafari, types / location, time per call | **105.7** / 48.75 µs | 133.75 / **44.4 µs** |
| Casafari, everything installed | **3.75 MB** | 6.28 MB |

OAuth2 tokens are fetched and renewed for you. Models use native typed properties, and retries, redirects, timeouts and proxies are configured in one `Configuration` object.

For met.no, the candidate installed 2.85 MB and OpenAPI Generator installed 1.88 MB. Multiple SDKs in one project share the runtime. Compared with the published project SDKs, the candidate's warm Pokémon lookup took 24.7% less time and Casafari's types call was within the observed timing variation. [Benchmarks and trade-offs](docs/why.md) · [Integrated replay and raw data](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11-regression-followup/REPORT.md#integrated-replay)

A separate December 11 replay measured PokeAPI list client setup plus first call on the final performance candidate. In 324 paired blocks per mode with captured responses, it took **3.799 ms** versus **3.845 ms** on the published stack without OPcache, and **1.551 ms** versus **1.587 ms** with warmed OPcache file cache. [PokeAPI cold startup replay](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11-pokeapi-list-cold/REPORT.md#final-repeat)

On the small `accounts` and `orders` contracts in the earlier commercial run, client construction plus the first call took **1.30× and 1.37×** as long as OpenAPI Generator's, respectively, in both OPcache modes. [Small API startup](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11/REPORT.md#small-api-startup)

In the final Stripe replay, the warm call returning 50 customers took **8.8–9.0% less time** across both OPcache modes than with the published sdk-generator 3.0.0, sdk-runtime 2.1.0 and typed-array 1.4.1. In a separate comparison against OpenAPI Generator 7.26 on the same Stripe contract, the candidate took **4.180 ms** to construct the client and retrieve one customer without OPcache, versus **89.626 ms**. Installed packages occupied **13.82 MB** and **68.83 MB**, respectively. [Stripe follow-up](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11-regression-followup/REPORT.md)

## In thirty seconds

```php
use PokeApiSDK\Client;
use PokeApiSDK\Configuration;
use PokeApiSDK\Params\Query\Api\V2\Pokemon\Get;
use PokeApiSDK\Resources\Api\V2\Pokemon;

$client = Client::connect(new Configuration());
$pokemon = $client->resource(Pokemon::class);

$page = $pokemon->get(new Get(limit: 20));
foreach ($page->results as $result) {
    echo $result->name, PHP_EOL;
}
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
| Upgrade an SDK or a hand-written client | [Migrating](docs/MIGRATING.md) |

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
