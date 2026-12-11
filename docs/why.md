# Why this runtime, and not a generic generator

This runtime and its generator produce typed SDKs for PHP 8.4 and share their transport, authentication and hydration code across packages. The measurements below show how installation size, memory use and local call time vary across contracts and responses. [sdk-generator](https://github.com/sdk-generator/sdk-generator)

The December 11 comparison generated SDKs from five contracts with 807 operations in total. The benchmark measures selected requests and records their fixtures, resolved dependencies and raw samples. [Earlier commercial report](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11/REPORT.md) · [Integrated replay](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11-regression-followup/REPORT.md)

## Stripe, 2026-12-11

The final Stripe startup replay used the same 612-operation contract and customer response with the updated candidate and OpenAPI Generator 7.26. Startup timings are medians from 24 paired blocks per OPcache mode. PHP heap retained is the increase from transport setup through two calls, with the first result kept in memory.

| Stripe customer lookup | Updated candidate | OpenAPI Generator 7.26 |
| --- | ---: | ---: |
| Client construction and first call, OPcache off | 4.180 ms | 89.626 ms |
| Client construction and first call, OPcache file cache | 1.646 ms | 15.172 ms |
| Generated PHP | 11,026,245 B | 66,836,032 B |
| Everything installed | 13,818,012 B | 68,825,995 B |
| PHP heap retained, OPcache off | 1,306 KiB | 28,753 KiB |

For `GET /v1/customers?limit=50`, the final 36-block replay measured 133.499 µs per warm call without OPcache versus 146.315 µs on the published stack, a reduction of 8.8%. With OPcache's file cache, the times were 127.049 and 139.663 µs, a reduction of 9.0%. The earlier Stripe list trials and startup figures remain available with their original versions and inputs. [Final Stripe replay](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11-regression-followup/REPORT.md) · [Earlier startup replay](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11/REPORT.md#stripe) · [Earlier list profiling](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/inputs/results/2026-12-11-stripe-profile/REPORT.md)

## Casafari and public APIs, 2026-12-11

The candidate generated all 195 operations in these four contracts. Warm timings are medians from 32 paired blocks per scenario on PHP 8.4 with mocked Guzzle transport. The public API cases used captured responses. Casafari used synthetic responses from its benchmark fixtures. [Integrated replay](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11-regression-followup/REPORT.md#integrated-replay)

| Contract | Generated PHP, candidate | Generated PHP, OpenAPI Generator 7.26 | Installed, candidate | Installed, OpenAPI Generator 7.26 |
| --- | ---: | ---: | ---: | ---: |
| Casafari, 46 operations | 962,282 B | 4,743,937 B | 3,754,207 B | 6,277,444 B |
| PokeAPI, 102 operations | 949,466 B | 5,149,007 B | 3,741,306 B | 6,684,101 B |
| Wikimedia, 35 operations | 239,943 B | 1,819,377 B | 3,031,839 B | 3,336,165 B |
| met.no, 12 operations | 57,499 B | 386,262 B | 2,849,366 B | 1,880,749 B |

Generated PHP counts source bytes. Installed size counts all files in the SDK and its production dependencies. Applications that install multiple generated SDKs share the same runtime.

| Scenario | Time, candidate | Time, OpenAPI Generator 7.26 | Peak PHP memory, candidate | Peak PHP memory, OpenAPI Generator 7.26 |
| --- | ---: | ---: | ---: | ---: |
| Casafari, types | 105.7 µs | 133.75 µs | 2,490 KiB | 2,397 KiB |
| Casafari, location | 48.75 µs | 44.4 µs | 2,616 KiB | 2,558 KiB |
| PokeAPI, one Pokémon | 2.479 ms | 6.452 ms | 9,772 KiB | 14,403 KiB |
| PokeAPI, list of 20 | 45.25 µs | 53.7 µs | 2,510 KiB | 3,502 KiB |
| Wikimedia, article | 77.55 µs | 138.85 µs | 2,438 KiB | 2,262 KiB |
| Wikimedia, top pages | 862.75 µs | 1,563.0 µs | 3,850 KiB | 4,358 KiB |
| met.no, compact forecast | 614.85 µs | 1,630.2 µs | 3,804 KiB | 4,909 KiB |
| met.no, complete forecast | 696.55 µs | 1,718.75 µs | 3,986 KiB | 5,090 KiB |

Compared with published sdk-generator 3.0.0, sdk-runtime 2.1.0 and typed-array 1.4.1, the warm Pokémon lookup took 24.7% less time (95% interval 23.7–26.1% less). Casafari's types call measured 105.70 µs against 105.75 µs (−0.05%, interval −2.79% to +2.57%). The earlier integrated run measured PokeAPI list setup plus first call at 3.880 ms on the published stack and 4.080 ms on that candidate (+5.2%, interval +1.1% to +7.9%). The separate native control gave 4.086 and 4.113 ms (+0.7%, interval −4.0% to +4.8%). [Integrated replay and uncertainty](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11-regression-followup/REPORT.md#integrated-replay)

The earlier commercial run measured higher candidate times for one Pokémon and Casafari types. It also measured a 7.0% increase for Wikimedia article-history setup plus first call, with reflection in the benchmark's compatibility helper. A separate 72-block test per OPcache mode used native constructors and measured +1.5% without OPcache (interval −1.3% to +4.3%) and −1.9% with its file cache (−5.0% to +1.4%). The integrated replay measured 4.200 ms for the updated candidate and 4.210 ms for the published stack. [Earlier commercial comparison](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11/REPORT.md) · [Wikimedia follow-up](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11-regression-followup/REPORT.md#wikimedia)

A later December 11 PokeAPI list replay measured 324 paired blocks per OPcache mode with the same captured response. Client setup plus first call went from **3.845 to 3.799 ms** with OPcache off (−1.21%, 95% interval −2.03% to −0.53%) and from **1.587 to 1.551 ms** with the warmed OPcache file cache (−2.23%, interval −3.16% to −1.14%). [Final PokeAPI cold startup replay](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11-pokeapi-list-cold/REPORT.md#final-repeat)

## Small API startup, 2026-12-11

The earlier commercial test uses synthetic `accounts` and `orders` fixtures to measure client construction plus the first call with mocked HTTP. Each median uses 36 fresh PHP processes per tool and cache mode. With OPcache off, `accounts` included 9 files during setup and 37 during the first call in the candidate, compared with 3 and 26 with OpenAPI Generator. For `orders` the counts were 9 and 36, compared with 3 and 26.

| Client construction and first call | Corrected candidate | OpenAPI Generator 7.26 | Ratio |
| --- | ---: | ---: | ---: |
| `accounts`, OPcache off | 3.683 ms | 2.829 ms | 1.30× |
| `accounts`, OPcache file cache | 1.426 ms | 1.100 ms | 1.30× |
| `orders`, OPcache off | 3.789 ms | 2.762 ms | 1.37× |
| `orders`, OPcache file cache | 1.524 ms | 1.114 ms | 1.37× |

All four confidence intervals for the change against the published project stack include zero. [Small API startup and raw samples](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11/REPORT.md#small-api-startup)

## What you write

**OAuth2 client credentials.** Configure the token URL, client ID and secret. The runtime fetches and caches the token, renews it before expiry and can replay a request once after a `401`.

```php
use SDKGenerator\Runtime\Configuration;
use SDKGenerator\Runtime\Security\{OAuth2Client, OAuth2ClientCredentials, OAuth2Endpoints, OAuth2Options, SecurityCredentials};

$configuration = new Configuration();
$configuration->securityCredentials = new SecurityCredentials([
    'OAuth2ClientCredentials' => new OAuth2ClientCredentials(
        new OAuth2Endpoints($tokenUrl),
        new OAuth2Client($clientId, $clientSecret),
        new OAuth2Options(scopes: ['api']),
    ),
]);
```

The OpenAPI Generator PHP client in this comparison accepts a token via `setAccessToken($token)`. Token acquisition, caching and renewal are managed by the caller. [Authentication](authentication.md)

**Typed properties.** The Casafari coordinate query takes floats, then checks the limits declared in the API contract.

```php
use CasafariSDK\Params\Query\Api\V1\References\Locations\ByCoordinates\Get;

$coordinates = new Get(latitude: 41.3874, longitude: 2.1686);
$coordinates->latitude = 41.4;
```

In OpenAPI Generator's model the same read is `$location->getName()`, and `$model->setLocationId('abc')` on an integer field stores the string without complaint: its setters have untyped parameters and check `null` and the limits the contract declares, not the PHP type of the value.

**Typed response decoding.** If an endpoint sends `"location_id": "abc"` for an integer, this runtime raises `InvalidResponseException` with the raw response. The OpenAPI Generator PHP decoder used in the comparison casts that value to `0`. [Validation](validation.md)

**Policies, not plumbing.** Retries with `Retry-After`, redirects with the safeguards a browser has, middleware, proxies, servers and server variables are one `Configuration` object. The generated PHP client of OpenAPI Generator has none of these; you configure Guzzle yourself.

## Where a generic generator is the better choice

We would rather you choose well than choose us:

- **You are on PHP older than 8.4.** This runtime needs 8.4 (property hooks); OpenAPI Generator's client runs on PHP 8.1.
- **Your contract uses something we refuse.** This generator is a deliberate subset of OpenAPI and rejects, with a message, what it does not support (remote `$ref`, structured XML models and some exotic compositions; see [Supported scope](https://github.com/sdk-generator/sdk-generator/blob/main/docs/SUPPORTED_SCOPE.md)). OpenAPI Generator covers more of the standard.
- **You need another language.** This is PHP only.
- **Your API is small and each request starts a process.** The `accounts` and `orders` startup measurements show lower client construction and first-call times with OpenAPI Generator 7.26. [Small API startup](#small-api-startup-2026-12-11) · [Historical startup measurements](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/README.md#last-results-2026-12-04)
- **You want answers checked.** An answer is read as the API sent it (decision D25): PHP's own type errors still refuse a value that does not fit, but a rule such as a length or a range is not checked on a response, and a field the API left out is simply not set. For an explicit check, call `validateForResponse()` on a DTO or `validateContents()` on a typed list. [Validation](validation.md)

## Why it is cheaper

- **One engine.** Hydration, serialization, authentication and errors live in the runtime. `composer update` picks up fixes when the SDK's runtime constraint permits that version.
- **Model rules run at assignment.** Generated PHP 8.4 `set` hooks check a value as it enters a model. The client serializes already-built models and reads response models without a schema-rule pass. Native request bodies can have operation-level input rules. [Validation](validation.md)
- **Inline hydration.** The generator writes, per model, a `match` that converts the common members directly, and leaves only the unusual ones to the general path.
- **Collections share their implementation.** Typed lists use [typed-array](https://github.com/sdk-generator/typed-array) and maps use the runtime's `Map`.
- **Only what you use is loaded.** Classes load on demand, and the installed package leaves out its tests and development files.
