# Why this runtime, and not a generic generator

This runtime and its generator produce typed SDKs for PHP 8.4 and share their transport, authentication and hydration code across packages. The measurements below show how installation size, memory use and local call time vary across contracts and responses. [sdk-generator](https://github.com/sdk-generator/sdk-generator)

The December 11 comparison generated SDKs from five contracts with 807 operations in total. The benchmark measures selected requests and records their fixtures, resolved dependencies and raw samples. [Commercial report](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11/REPORT.md)

## Stripe, 2026-12-11

The commercial benchmark used the same 612-operation contract and customer response with the corrected candidate and OpenAPI Generator 7.26. Startup timings are medians from 36 paired blocks of fresh processes. PHP heap retained is the increase from transport setup through two calls, with the first result kept in memory.

| Stripe customer lookup | Corrected candidate | OpenAPI Generator 7.26 |
| --- | ---: | ---: |
| Client construction and first call, OPcache off | 4.24 ms | 87.71 ms |
| Client construction and first call, OPcache file cache | 1.69 ms | 15.33 ms |
| Generated PHP | 11,026,245 B | 66,836,032 B |
| Everything installed | 13,825,152 B | 68,825,995 B |
| PHP heap retained, OPcache off | 1,374 KiB | 28,753 KiB |

[Commercial benchmark and exact revisions](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11/REPORT.md)

For `GET /v1/customers?limit=50`, the corrected candidate took **8.6–10.9% less time per warm call** than a Stripe SDK generated with sdk-generator 3.0.0, sdk-runtime 2.1.0 and typed-array 1.4.1. Without OPcache the published stack took 152.9–156.9 µs and the corrected candidate 138.8–139.8 µs per call across two series. With OPcache's file cache, the medians were 144.7–148.7 µs and 132.2–135.9 µs. The paired confidence intervals were below zero for all four comparisons. A third series reduced warm call time by 11.2% without OPcache and by 7.3% with its file cache. Both variants sent the same request and hydrated the same data through mocked Guzzle transport. [Stripe profile, measurements and exact inputs](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/inputs/results/2026-12-11-stripe-profile/REPORT.md)

## Casafari and public APIs, 2026-12-11

Both generators produced SDKs for all 195 operations in these four contracts. Warm timings are medians from 36 paired blocks per scenario on PHP 8.4 with mocked Guzzle transport. The public API cases used captured responses. Casafari used synthetic responses from its benchmark fixtures. [Commercial benchmark](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11/REPORT.md)

| Contract | Generated PHP, candidate | Generated PHP, OpenAPI Generator 7.26 | Installed, candidate | Installed, OpenAPI Generator 7.26 |
| --- | ---: | ---: | ---: | ---: |
| Casafari, 46 operations | 962,282 B | 4,743,937 B | 3,761,347 B | 6,277,444 B |
| PokeAPI, 102 operations | 918,862 B | 5,149,007 B | 3,717,842 B | 6,684,101 B |
| Wikimedia, 35 operations | 239,943 B | 1,819,377 B | 3,038,979 B | 3,336,165 B |
| met.no, 12 operations | 57,499 B | 386,262 B | 2,856,506 B | 1,880,749 B |

Generated PHP counts source bytes. Installed size counts all files in the SDK and its production dependencies. Applications that install multiple generated SDKs share the same runtime.

| Scenario | Time, candidate | Time, OpenAPI Generator 7.26 | Peak PHP memory, candidate | Peak PHP memory, OpenAPI Generator 7.26 |
| --- | ---: | ---: | ---: | ---: |
| Casafari, types | 121.0 µs | 142.0 µs | 2,494 KiB | 2,397 KiB |
| Casafari, location | 53.8 µs | 49.2 µs | 2,620 KiB | 2,558 KiB |
| PokeAPI, one Pokémon | 3.692 ms | 6.941 ms | 9,782 KiB | 14,396 KiB |
| PokeAPI, list of 20 | 47.6 µs | 55.8 µs | 2,508 KiB | 3,495 KiB |
| Wikimedia, article | 78.5 µs | 134.2 µs | 2,435 KiB | 2,255 KiB |
| Wikimedia, top pages | 923.8 µs | 1,647.8 µs | 3,848 KiB | 4,351 KiB |
| met.no, compact forecast | 597.5 µs | 1,613.0 µs | 3,802 KiB | 4,933 KiB |
| met.no, complete forecast | 740.0 µs | 1,840.2 µs | 3,983 KiB | 5,114 KiB |

Against published sdk-generator 3.0.0, sdk-runtime 2.1.0 and typed-array 1.4.1, the candidate's median warm wall time was 5.9% higher for one Pokémon (95% interval 3.8–8.7%) and 10.6% higher for Casafari types (6.1–14.0%). Wikimedia article-history client setup and first call took 7.0% longer (2.3–11.6%). The same runs include both baselines and record uncertainty for every case. [Commercial benchmark](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11/REPORT.md)

## Small API startup, 2026-12-11

The synthetic `accounts` and `orders` fixtures measure client construction plus the first call with mocked HTTP. Each median uses 36 fresh PHP processes per tool and cache mode. With OPcache off, `accounts` included 9 files during setup and 37 during the first call in the candidate, compared with 3 and 26 with OpenAPI Generator. For `orders` the counts were 9 and 36, compared with 3 and 26.

| Client construction and first call | Corrected candidate | OpenAPI Generator 7.26 | Ratio |
| --- | ---: | ---: | ---: |
| `accounts`, OPcache off | 3.683 ms | 2.829 ms | 1.30× |
| `accounts`, OPcache file cache | 1.426 ms | 1.100 ms | 1.30× |
| `orders`, OPcache off | 3.789 ms | 2.762 ms | 1.37× |
| `orders`, OPcache file cache | 1.524 ms | 1.114 ms | 1.37× |

All four confidence intervals for the change against the published project stack include zero. [Small API startup and raw samples](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11/REPORT.md#small-api-startup)

## What you write

**Authentication that works.** The API declares OAuth2 client credentials, so you give the SDK a client id and a secret and it fetches the token, keeps it and renews it before it expires, replaying a call once after a `401`:

```php
$configuration->securityCredentials = new SecurityCredentials([
    'OAuth2ClientCredentials' => new OAuth2ClientCredentials(
        new OAuth2Endpoints('https://api.casafari.com/oauth/token'),
        new OAuth2Client($clientId, $clientSecret),
        new OAuth2Options(scopes: ['api']),
    ),
]);
```

OpenAPI Generator's client gives you `setAccessToken($token)`: getting the token, storing it and renewing it every 30 minutes is your code. The same goes for the authorization code flow with PKCE, OpenID Connect discovery, ID token validation and scope checks, which this runtime has.

**Models you use like PHP.** A property is a property, typed natively, with no getters and setters:

```php
$location->name;                 // string
$params->latitude = 41.3874;     // a float; "north" is a TypeError, 91 is refused
```

In OpenAPI Generator's model the same read is `$location->getName()`, and `$model->setLocationId('abc')` on an integer field stores the string without complaint: its setters have untyped parameters and check `null` and the limits the contract declares, not the PHP type of the value.

**An answer that does not fit fails loudly.** If a server sends `"location_id": "abc"` for an integer, this runtime raises `InvalidResponseException` carrying the raw response; OpenAPI Generator's client turns it into `0` and carries on. (Details of what is and is not checked, and why an answer is otherwise trusted, in [Validation](validation.md).)

**Policies, not plumbing.** Retries with `Retry-After`, redirects with the safeguards a browser has, middleware, proxies, servers and server variables are one `Configuration` object. The generated PHP client of OpenAPI Generator has none of these; you configure Guzzle yourself.

## Where a generic generator is the better choice

We would rather you choose well than choose us:

- **You are on PHP older than 8.4.** This runtime needs 8.4 (property hooks); OpenAPI Generator's client runs on PHP 8.1.
- **Your contract uses something we refuse.** This generator is a deliberate subset of OpenAPI and rejects, with a message, what it does not support (remote `$ref`, structured XML models and some exotic compositions; see [Supported scope](https://github.com/sdk-generator/sdk-generator/blob/main/docs/SUPPORTED_SCOPE.md)). OpenAPI Generator covers more of the standard.
- **You need another language.** This is PHP only.
- **Your API is small and each request starts a process.** The `accounts` and `orders` startup measurements show lower client construction and first-call times with OpenAPI Generator 7.26. [Small API startup](#small-api-startup-2026-12-11) · [Historical startup measurements](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/README.md#last-results-2026-12-04)
- **You want answers checked.** An answer is read as the API sent it (decision D25): PHP's own type errors still refuse a value that does not fit, but a rule such as a length or a range is not checked on a response, and a field the API left out is simply not set. If your API is not trustworthy, validate in your own code.

## Why it is cheaper

- **One engine.** Hydration, serialization, authentication and errors are in the runtime; a fix reaches every SDK with a `composer update`.
- **Nothing is checked twice.** A value is checked where it enters a model (a PHP 8.4 `set` hook). A call only serializes, and an answer is read without a second pass.
- **Inline hydration.** The generator writes, per model, a `match` that converts the common members directly, and leaves only the unusual ones to the general path.
- **Typed collections and maps** reuse one small library, [TypedArray](https://github.com/sdk-generator/typed-array), instead of generating a class of array plumbing per list.
- **Only what you use is loaded.** Classes load on demand, and the installed package leaves out its tests and development files.
