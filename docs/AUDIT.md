# Audit: sdk-runtime + sdk-generator against OpenAPI Generator

The original audit compared generated PHP, client behavior and code duplication with OpenAPI Generator 7.10.0. The sections below preserve the original measurements and later investigations. [OpenAPI Generator](https://openapi-generator.tech)

The early Casafari measurement (46 operations, runtime 1.12 and generator 1.14) found call times of 0.74–1.01× those of OpenAPI Generator. Small-contract startup timings are recorded in the speed history below. Generator 1.3.0 added support for the `oauth2` and `openIdConnect` schemes identified by this audit. [Performance and compatibility trade-offs](#where-we-are-not-better)

State of the first measurement: sdk-runtime 1.1.1, sdk-generator 1.3.0 and typedarray 1.1.0. Later work is recorded in the sections that say so and in the [changelog](../CHANGELOG.md); at the last update: sdk-runtime 1.10.1, sdk-generator 1.10.0, typedarray 1.2.0.

The 2026-12-08 input-mode study compared two earlier generations of the project's SDK and includes its Stripe startup measurements. The 2026-12-11 Stripe profile compares the corrected candidate with the published sdk-generator 3.0.0, sdk-runtime 2.1.0 and typed-array 1.4.1. Warm calls returning 50 customers took 8.6–10.9% less time with the corrected candidate across the four paired comparisons. [2026-12-08 input-mode study](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/inputs/results/2026-12-08-owned-serialization/REPORT.md) · [2026-12-11 Stripe profile](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/inputs/results/2026-12-11-stripe-profile/REPORT.md)

The December 11 commercial rerun compared the corrected candidate, the published project packages and OpenAPI Generator 7.26 in 36 paired blocks per case. The candidate generated all 195 operations across Casafari, PokeAPI, Wikimedia and met.no. It used less generated PHP on all four contracts and less installed space on three. Candidate warm wall time was higher than the published project packages for the Pokémon and Casafari types cases (5.9% and 10.6%). The startup comparisons measured client construction plus the first call for Stripe, `accounts` and `orders`. [Commercial report](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11/REPORT.md) · [Small API startup](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11/REPORT.md#small-api-startup)

The original Wikimedia article-history result used a compatibility helper to construct path parameters. In a follow-up of 72 paired blocks per OPcache mode, the benchmark used each SDK's regular constructor and verified the same request and 31 result rows. The candidate's median client setup plus first call changed by +1.5% without OPcache (95% interval −1.3% to +4.3%) and −1.9% with its file cache (−5.0% to +1.4%). The diagnostic profile showed that more autoload work happened during response decoding and less during initialization. [Wikimedia follow-up](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11-regression-followup/REPORT.md#wikimedia)

In the integrated replay, warm latency for one Pokémon fell 24.7% compared with the published project stack. The Casafari types change was within the measured variation. The PokeAPI list setup and first call increased from 3.880 to 4.080 ms (+5.2%, 95% interval +1.1% to +7.9%). For Wikimedia article history the same measure was 4.200 ms against 4.210 ms published. [Integrated replay](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11-regression-followup/REPORT.md#integrated-replay)

The December 11 PokeAPI cold startup follow-up replayed client construction and the first list call in 324 paired blocks per OPcache mode. It measured 3.845 to 3.799 ms with OPcache off and 1.587 to 1.551 ms with the warmed file cache, from the published stack to the final performance candidate. [PokeAPI cold startup follow-up](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11-pokeapi-list-cold/REPORT.md#final-repeat)

## What the audit changed

Running the same scenarios against both tools found weaknesses in ours, which were fixed and released:

- A field the schema does not declare broke a call; answers now ignore it ([D14](DECISIONS.md)). Hand-built models stay strict.
- Bad answers surfaced as four unrelated exception types; they are now one `InvalidResponseException` that keeps the raw response.
- A call was about 25% slower than it needed to be; class kinds and property types are cached per class and collection items are validated once.
- The generator rejected `oauth2` and `openIdConnect` schemes; it supports them since 1.3.0.
- The typed-collection package had bugs (`exchangeArray()` skipped validation, interfaces were refused, `(string) $array` threw on PHP 8); typedarray 1.1.0 fixes them and adds union types.
- Unreferenced code was removed from the generator (see [Junk code](#3-junk-code)).

## Method

The original audit used three specifications. The OpenAPI 3.0 `accounts` and `catalog` fixtures have two routes each. The Casafari OpenAPI 3.1 fixture has 96 operations and 2,244 model properties. Run the recipe from the sdk-benchmark repository. [Runtime benchmarks](https://github.com/sdk-generator/sdk-benchmark/tree/main/runtime)

```bash
java -jar openapi-generator-cli-7.10.0.jar generate -g php -i runtime/audit/specs/accounts-openapi30.json -o out/oag-accounts-openapi30 --skip-validate-spec
# our generator, same spec, into out/ours-accounts-openapi30 (see sdk-generator docs)
python3 runtime/audit/measure.py out/oag-accounts-openapi30 out/ours-accounts-openapi30
AUDIT_AUTOLOAD=… AUDIT_OUT=out php runtime/audit/scenarios.php   # identical user scenarios, mocked HTTP
AUDIT_AUTOLOAD=… AUDIT_OUT=out php runtime/audit/bench.php ours   # and: oag
```

`measure.py` strips comments and counts only PHP code. "Repeated lines" are code lines that occur more than once inside the same SDK.

## 1. Generated code

| Spec | Tool | Files | PHP code lines | Methods | Untyped params | Untyped props | Repeated-line share |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: |
| accounts | OpenAPI Generator | 27 | 1,363 | 171 | 86 / 148 | 41 / 47 | 46% |
| accounts | **ours** | 13 | **128** | 8 | **0** / 8 | **0** / 14 | 17% |
| catalog | OpenAPI Generator | 27 | 1,403 | 177 | 89 / 151 | 41 / 47 | 47% |
| catalog | **ours** | 13 | **133** | 8 | **0** / 8 | **0** / 17 | 22% |
| casafari | OpenAPI Generator | 744 | 62,116 | 8,116 | 3,250 / 4,832 | 1,482 / 1,886 | 89% |
| casafari | **ours** | 939 | **14,343** | 96 | **0** / 94 | **0** / 2,244 | 72% |

- **4–10× less generated PHP** (10.7× on the small specs, 4.3× on Casafari). Serialization, validation, auth, retries and error handling live once in the runtime, not in every SDK.
- **Fully typed.** Ours has no untyped parameter or property. OpenAPI Generator leaves ~60% of parameters and ~80% of properties untyped.
- **Methods:** 96 for 96 Casafari operations (one per route). OpenAPI Generator emits 8,116 (getters, setters, `*WithHttpInfo`, `*Async`, `*Request` variants).
- Our file count on Casafari is higher because each model is its own small class; code lines are what a reader and a reviewer carry.

## 2. Ease of use

The same user scenarios ran against both SDKs with a mocked HTTP client. "http" counts the requests passed to that client. [Scenario script](https://github.com/sdk-generator/sdk-benchmark/blob/main/runtime/audit/scenarios.php)

| Scenario | OpenAPI Generator | Ours |
| --- | --- | --- |
| Typed GET, create from a model | works | works |
| Required field missing in the request model | **sends the request** (http=1) | rejected before sending (http=0), names model and field |
| Wrong type for a path id (`"abc"` for an int) | **sends the request** | `TypeError`, nothing sent |
| Value outside an enum | `InvalidArgumentException` | `TypeError` (typed enum property) |
| 404 with a JSON body | `ApiException` (body as text) | `ApiException` with the decoded error model in `$payload` and the raw response |
| Server adds an unknown field | works | works (ignored when reading) |
| `id` is `"x"` where an int is declared | **silently returns `'0'`** | `InvalidResponseException` with the response |
| Empty body on a 200 | `ApiException` (message only) | `InvalidResponseException` with the response and the JSON error |

What this means for a developer:

- Mistakes are caught on the client, before a network call, and the message names the field.
- A bad answer is never silently coerced. One exception type (`InvalidResponseException`) covers every unreadable success body and keeps the raw response.
- Typed properties, enums and collections work with IDE completion and static analysis.
- Documentation is written once for every SDK (`docs/`) rather than generated per SDK, and every public name is covered by a snapshot test.

Two weaknesses found by running these scenarios were fixed as a result: unknown response fields used to throw, and bad answers surfaced as four unrelated exception types ([D14](DECISIONS.md)).

## 3. Junk code

- Generated SDKs carry no tests, CI files, `git_push.sh`, composer boilerplate or per-SDK docs: 13 files instead of 27 for the small specs; `src` only.
- Runtime and generator were reviewed for dead code, over-long methods, over-long argument lists and duplicate logic ([DECISIONS.md](DECISIONS.md), R1–R5, D1–D13). `ApiClient` went from 797 to 363 lines; no public constructor takes more than 6 arguments (configuration objects only); the only long constructor (`Operation`, 28 properties) is private.
- In `sdk-generator`, superseded milestone documents, the Spanish quickstart and the benchmarks of the old architecture were deleted. A dead-code sweep checked every class, method and constant for a reference anywhere in `src`, `tests`, `ci` and the docs, and every property for a read. The runtime had nothing unreferenced (three public `DTO` methods are API for users). The generator had a class and five methods, all removed (generator PR #68). A coverage run of the runtime's 514 tests found 16 methods the suite never executes; all are reachable or public API, so they are untested, not dead. Three contract fields in the generator are stored but not read (`unparsedSchema`, `hasDefault`, `links`); they describe the parsed document and were kept.

## Where we are not better

1. **Speed.** *The December 4, 2026 Casafari flat and nested calls took 0.74× and 1.04× the OpenAPI Generator time. In the runtime and generator 2.0.0 rerun, the first `accounts` call took 1.26× without OPcache and 1.25× with its file cache. Warm calls took 1.08× for `accounts` and 0.73× for `orders`. The figures below document earlier runs. [December 4 results and run links](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/README.md#last-results-2026-12-04)* One mocked call through Guzzle, measured by the manual [Audit speed workflow](https://github.com/sdk-generator/sdk-benchmark/actions/workflows/audit-speed.yml) (same runner, PHP 8.4, our SDK from the published generator 1.6.0 and runtime 1.4.2 against OpenAPI Generator 7.26.0, best of 7 interleaved runs of 20,000 calls): OpenAPI Generator 30.6 µs, ours 44.2 µs (≈1.44×). Initialization (≈0.7–1 ms) and peak memory (4.0 MiB) are equal. The gap did not move with the validation change (D19): validation was never the main cost. What OpenAPI Generator does not do per call is what we do: security selection, error decoding, retry and redirect policies, and checking the answer. We claim no performance advantage. To repeat the measurement, dispatch Audit speed from the sdk-benchmark repository. **Where the time goes** (Audit speed profile mode, Xdebug, PHP 8.4, one `getById`): Guzzle 48% of the self time (both SDKs pay it), our runtime 40%, PHP built-ins 8%, typedarray 2%, the generated SDK 0.4%. Inclusive: the transport 44% (Guzzle's dispatch alone 36%), building the answer's models 22%, building the request 6%, wrapping the response 4%. **What we tried:** a fast path for scalars of the declared type (−5.7% on PHP 8.3 without hooks, −1.2% on PHP 8.4 with hooks, measured in CI against the published runtime), caching a collection's item type (−2%), skipping the level check for models with nothing to check, caching the discriminator test and guards on the request path (no measurable change). None was worth a release and they were not kept. **What moved it:** hydration generated per model (runtime 1.5.0 with sdk-generator 1.7.0): a generated model converts scalars, enum cases, plain nested models and lists of scalars inline and leaves everything else to the general path. Measured in the same workflow, mode "checkout", on PHP 8.4 (best of 7, same runner, one `getById`): published runtime and generator 53.6 µs, branches 48.4 µs (−9.7%), against 37.4 µs for OpenAPI Generator: about 1.29× instead of 1.43×. Hydrating the answer's models went from about 23% of a call to 16%. **Lists of models** (runtime 1.6.0 with sdk-generator 1.8.0): a list of plain nested models is also built inline. Measured with the `orders-openapi30` scenario (a list of 8 models), PHP 8.4, best of 7: published 59.4 µs, branches 53.6 µs (−9.8%), against 53.0 µs for OpenAPI Generator, that is parity (1.01×); the list scenario favours us because OpenAPI Generator spends more per nested object. **Transport chain** (runtime 1.6.1): with no middleware, default headers, retries or redirects, a call is one dispatch, and a call with no query string skips the query serializer: about 6% less per call (published 86.1 µs, branch 81.0 µs in one run on a slow runner, PHP 8.4). Outside Guzzle, what the chain costs is now about 4% of a call (it was about 8%); what is left is glue in pieces of about 1% each. Caching the body kind and sharing the empty security object were tried and made no measurable difference.
2. **Security schemes: all supported.** `apiKey` (header, query, cookie), HTTP basic and bearer, `oauth2` (client credentials, authorization code with PKCE, password, implicit), `openIdConnect` (with discovery of the provider's endpoints) and, in OpenAPI 3.1, `mutualTLS` (a client certificate) are validated, generated and executed; the scopes an operation requires are checked against the token's before a call is sent. The generated SDK carries the `openIdConnectUrl` of a scheme but not OAuth2 endpoints, so an OAuth2 provider is built by hand (or from the discovery). ID tokens can be validated (`IdTokenValidator`).
3. **`lastResponse()` is instance state**, so one client instance must not be shared between concurrent tasks.
4. **Other languages.** OpenAPI Generator targets dozens; we target PHP only.

## Conclusion

The original three fixtures showed smaller generated PHP and fully typed model fields and parameters. The client scenarios demonstrated typed inputs, decoded error bodies and a single exception for unreadable success responses. The timing comparisons vary by operation and by startup mode. [December 11 integrated replay](https://github.com/sdk-generator/sdk-benchmark/blob/main/benchmark/commercial/results/2026-12-11-regression-followup/REPORT.md#integrated-replay)
