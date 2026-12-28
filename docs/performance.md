# HTTP performance in SDK Runtime 4.0.0 and 3.0.0

These measurements predate SDK Runtime 5.0.0.

An application reads a user, edits three nested values and submits the result. With OPcache on and a warm connection, this two-request cycle took **237 µs** on SDK Runtime 4.0.0 and **416 µs** on 3.0.0. A separate service process received and checked the requests over HTTP on the same host. Remote network latency and provider processing time vary by integration.

## Warm calls with one connection

Each cell shows **3.0.0 → 4.0.0**. Elapsed and CPU times are per operation. The edit cycle includes both HTTP calls. Memory is the additional peak during the warm batch.

| Workload | Elapsed (µs) | Client CPU (µs) | PHP peak (KiB) |
| --- | ---: | ---: | ---: |
| GET a person and two pets | 188.6 → 104.3 | 154.4 → 77.2 | 17.8 → 17.4 |
| GET a company with an empty list | 180.2 → 96.1 | 148.1 → 70.8 | 17.8 → 16.9 |
| POST an edited user | 225.9 → 123.4 | 186.9 → 95.2 | 26.3 → 17.2 |
| GET, edit and POST | 416.3 → 237.2 | 345.7 → 180.3 | 28.3 → 19.0 |
| GET a user with 100 pets | 399.8 → 249.3 | 349.4 → 210.0 | 110.8 → 106.5 |
| GET a user with 350 kB of JSON | 440.6 → 311.1 | 392.9 → 273.3 | 700.4 → 1039.4 |

The two profiles exercise different discriminator branches. The standalone POST starts with a prepared DTO and returns a hydrated user. The edit cycle also reads the original user and changes the first name, city and first pet's name.

**Large responses cost more memory here.** Most of the 350,000-byte document is a single string. SDK Client keeps this response in its 1 MiB memory buffer. The warm call saved about 129 µs while the PHP peak rose by 339 KiB. A long string and a list of small DTOs put different demands on memory. Use [downloads](transport.md#downloads) for files that can go straight to disk.

## First use and alternating accounts

These are the same person GETs with one connection or two independently configured connections. With A/B, the cold measurement includes the first GET for **each** account. The warm result is always per GET. Each response had to match the calling account.

| OPcache | Accounts | Cold (µs) | Cold peak (KiB) | Warm (µs) | Warm peak (KiB) |
| --- | --- | ---: | ---: | ---: | ---: |
| On | A | 768.3 → 530.1 | 68.4 → 43.0 | 188.6 → 104.3 | 17.8 → 17.4 |
| On | A/B | 1057.9 → 695.9 | 93.5 → 53.9 | 195.5 → 106.7 | 17.8 → 17.4 |
| Off | A | 7856.9 → 3279.2 | 2744.2 → 1074.7 | 201.1 → 109.8 | 17.3 → 17.4 |
| Off | A/B | 8231.9 → 3559.4 | 2753.8 → 1076.5 | 201.3 → 106.8 | 17.3 → 17.4 |

## What the comparison covers

- The baseline used SDK Runtime 3.0.0, Guzzle 7.19.1 and Typed Array 1.5.0. The 4.0.0 build used SDK Client 0.2.0 and Typed Array 2.0.0. We measured the release code before tagging and verified that the installed dependency sources matched the benchmark. The comparison measures the complete client stack. It cannot isolate the contribution of any one library.
- Production Composer installs in clean consumers occupied approximately **2.77 MB** and **1.63 MB** respectively. This is the sum of file sizes under `vendor/` at measurement time, including Composer metadata. Development tools, PHP and system libraries are excluded. Distribution contents can change that total.
- The run used Linux containers, PHP 8.4.28, libcurl 8.14.1, JIT disabled and HTTP/1.1 over loopback without TLS. Each value is a median across 48 matched blocks, with six balanced execution orders in each of eight workers per OPcache setting.
- Cold starts at Composer autoload in a fresh PHP request and includes client setup. The interpreter is running. With OPcache enabled the bytecode is already cached. Warm batches reuse the same clients after four or six warm-up iterations. Each measured batch contains 10 to 72 iterations per variant.
- Elapsed time uses `hrtime()`. CPU is user plus system time for the client process from `getrusage()`. The PHP peak is the increase above the phase's initial usage, measured with `memory_get_peak_usage(false)` after resetting the peak. It excludes shared OPcache, memory outside the PHP allocator and the server process.

[Why SDK Runtime](why.md) · [Guides](README.md)
