# Why use sdk-runtime

The hand-written Redsys SDK signs payment requests and verifies the gateway’s replies. It relies on sdk-runtime to send those requests and hydrate the JSON reply into a Redsys envelope DTO. The payment SDK can focus its tests on payment behavior, and the runtime tests the shared request and response handling. A fix to that shared code can reach several SDKs through a compatible Composer update. [Write a client by hand](writing-an-sdk-by-hand.md) · [Redsys SDK](https://github.com/sdk-generator/redsys-sdk)

## Configure each integration

The setup is the same when you add another API or connect the same SDK to another account. Give the client its own server, credentials, timeouts, and retry policy. Here is a Mollie client with a five-second timeout and up to two attempts for requests eligible for retry.

```php
use MollieSDK\Client;
use SDKGenerator\Runtime\Configuration;
use SDKGenerator\Runtime\Security\SecurityCredentials;
use SDKGenerator\Runtime\Transport\RetryPolicy;

$configuration = new Configuration();
$configuration->baseUrl = 'https://api.mollie.com/v2';
$configuration->securityCredentials = new SecurityCredentials([
    'bearerAuth' => $mollieApiKey,
]);
$configuration->timeout = 5;
$configuration->retryPolicy = new RetryPolicy(maxAttempts: 2);

$mollie = Client::connect($configuration);
```

Create a separate configuration for each connection to keep its settings independent. The same setup works for an internal service with an API key, a public API with OAuth2, or a client that uploads files and reads a stream. [Two clients in one application](../README.md#one-runtime-to-call-them-all) · [Authentication](authentication.md) · [Transport and servers](transport.md) · [Responses and streams](responses.md)

## Why use DTOs

A method such as `create(Order $order): Receipt` tells you what to pass and what you get back. Declared properties give your editor names and types for completion and help you catch mistakes before a call. In the hand-written SDK example, `Receipt` exposes the JSON field `receipt-id` as `receiptId`, a PHP `string`.

```php
$receipt = $client->create($order);
$receipt->validateForResponse();
echo $receipt->receiptId;
```

`Model` provides typed fields and validation. `DTO` builds on it to hydrate objects from JSON and serialize them back to JSON. Field rules apply as you build input models. Reading a response checks declared PHP types and enum cases. Call `validateForResponse()` when you also need to check required fields and schema rules for the whole DTO.

The application can use the DTO as its working representation across layers. That saves a separate mapping step and can avoid keeping a second copy of the response data in memory. The memory footprint depends on the payload and on which objects the application retains. [Hand-written model example](writing-an-sdk-by-hand.md#2-the-models) · [Validation](validation.md)

## Where the savings come from

- **One installed runtime.** When SDKs in the same application require a compatible version, Composer installs the shared package once. Adding an SDK adds its API-specific code while reusing the HTTP, authentication, and validation code already installed.
- **Less repeated work per call.** Within a PHP execution, the runtime prepares operation metadata once per resource class, HTTP method, and path. In a separate Casafari test, replacing a PHP callback per element with a loop over the same 220 strings lowered median warm elapsed time from 117.2 to 107.7 µs. That experiment changed the scalar-list check in the runtime and kept the SDK and response fixed. [Casafari experiment](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11-regression-followup/REPORT.md#casafari)
- **Incremental processing for large responses.** Streaming operations can yield JSON lines or server-sent events one at a time. With a streaming transport, an application that processes and discards each item can keep less data in memory. [Streaming responses](responses.md#streaming)

## CPU, memory, and installed size

The December 11 replay compared complete PHP SDKs generated from the same API contracts. One build used sdk-generator, sdk-runtime, and typed-array. The other used the PHP output of OpenAPI Generator 7.26. The timing and memory figures are medians from 32 paired blocks per scenario on PHP 8.4.28. Both clients received the same mocked response, with networking disabled. Warm timings exclude process startup and warm-up. [Measured revisions, method, and raw samples](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11-regression-followup/REPORT.md#integrated-replay)

| Workload | Metric | SDK with sdk-runtime and typed-array | OpenAPI Generator 7.26 SDK |
| --- | --- | ---: | ---: |
| PokeAPI, one Pokémon | CPU per warm call | 2.479 ms | 6.435 ms |
| PokeAPI, one Pokémon | Peak PHP memory | 9,772 KiB | 14,403 KiB |
| PokeAPI SDK | Installed size | 3,741,306 bytes | 6,684,101 bytes |
| met.no, compact forecast | CPU per warm call | 614.85 µs | 1,630.15 µs |
| met.no, compact forecast | Peak PHP memory | 3,804 KiB | 4,909 KiB |
| met.no SDK | Installed size | 2,849,366 bytes | 1,880,749 bytes |

- **CPU** is user plus system CPU time per call.
- **Peak PHP memory** is the highest amount of memory in use as reported by PHP during the benchmark, including the fixture and harness.
- **Installed size** is the sum of regular file sizes for one SDK installation, including production dependencies and package files.

PokeAPI used less of all three resources in this run. The met.no SDK used less CPU and peak PHP memory for the compact forecast, while its installation occupied more space. These figures describe the complete SDKs for the workloads shown. The benchmark archive includes other payloads, earlier comparisons, and cold-start measurements. [Benchmark archive](https://github.com/sdk-generator/sdk-benchmark/tree/main/benchmark)
