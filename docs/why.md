# One runtime for independent integrations

A checkout may read inventory, charge a card and arrange delivery. Each service has its own credentials, response types and failure modes. A team using SDK Runtime learns one way to express all three operations. Each SDK supplies its own resource classes and a separate connector.

```php
InventorySDK::connect(new Connector('https://stock.example.com'));
BillingSDK::connect(new Connector('https://payments.example.com', auth: [new Bearer($token)]));
```

The two SDK bases each use the `ApiClient` trait. Changing billing credentials leaves inventory alone. A sandbox request can supply a connector for that call while a worker continues using the production default. See [connections and accounts](usage.md#connections-and-accounts).

## Why a DTO helps

A property such as `$order->customer->email` gives the IDE a declared type and gives the reader a name to follow. A wire alias such as `customer-email` belongs beside the property. The caller can edit a nested field directly. When an operation prepares that object for sending, the runtime applies the wire names and checks the final values, including changes made after hydration.

PHP checks native property types. [Attributes](validation.md) describe additional requirements. DTOs can retain just the fields the integration uses, or preserve unknown keys in a typed map. Object size depends on the fields and collection shape. For a large feed, processing one record at a time can avoid retaining the whole list.

## What the integrations share

Composer installs one compatible copy of each common library in the application. SDK Client implements HTTP and formats, Typed Array handles collection types and SDK Runtime maps each operation to PHP values. The same arrangement works for a [hand-written integration](writing-an-sdk-by-hand.md). Generation is optional.

> The measurements below are historical results from the linked SDK builds. They do not measure the 4.x development branch or isolate the cost of a DTO.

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
