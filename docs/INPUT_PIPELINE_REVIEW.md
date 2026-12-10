# Review of separate-input responsibilities

Reviewed 2026-12-08 against runtime c17c75c and generator f0fa8b5, before rerunning benchmarks. Goal: Model owns automatic model checks at construction/assignment; each input type owns its wire representation; ApiClient delegates preparation and handles execution.

## Confirmed findings

1. **Serializers are bypassed.** QueryParams::__toString() and FormBody::__toString() are not used by executeInputs. Query formatting is reconstructed from operation metadata later; form encoding is called directly by RequestBody. Standalone conversion and an HTTP call have separate dispatch paths.
2. **Headers and CookieParams have no serialization behavior.** Both classes are empty. ApiClient extracts their fields and assembles cookies itself. Headers need a PSR-7 map of strings; cookies need a Cookie string. Casting a header group to string cannot replace the map expected by PSR-7.
3. **Single-location objects use a combined-location extractor.** Param::toArray calls InputBuilder::operationFields, creates path/query/header/cookie groups plus body bookkeeping, and merges the groups again. It also checks supported parameter shapes before the actual serializers do so. Confirmed bug: wire name `7` becomes key `0` through array_merge; an anonymous Headers with OPERATION_FIELDS header `7 => code` reproduces it.
4. **An intermediate RequestInput is discarded.** executeInputs calls InputBuilder::build, then constructs another RequestInput copying path/body fields. The earlier diagnostic did not establish a consistent timing improvement from eliminating this alone; removing it is still the correct responsibility split.
5. **The generator renders unused legacy classes.** PhpOperationRequestEmitter::emitExecutable renders the combined parameters class even in separate mode, then unsets it and renders the separated classes. Collision checks must be preserved directly rather than generating discarded source.
6. **Serialization metadata has two owners.** Query formats/content/allowReserved are emitted both in the parameter class and the operation, from separate generation logic. Header/cookie behavior is only emitted on the operation. Separate inputs need their own metadata; legacy operation metadata stays for legacy callers. A schema DTO reused as JSON/form/multipart must retain its identity, so operation-specific body encoding remains operation context.

## Additional observations requiring care

- DTO's constructor invokes Constraints directly for raw JSON Schema before hydration; Model checks the resulting model afterward. This is validation outside the intended owner, but raw and hydrated objects are not automatically equivalent. Preserve raw-input semantics when consolidating ownership; do not simply delete either check.
- Model still contains JSON output helpers and the legacy OPERATION_FIELDS definition. Its required-field logic knows that wire parameters omit nulls. This is coupling to the old combined-input design, not proof that every helper should be moved in this change.
- RequestBody recomputes media classification and checks immutable encoding metadata on every call, whereas RequestParameters already caches its metadata check per operation. This can be resolved once per operation without caching model validity.
- Primitive stringification is repeated across RequestParameters and ParameterValues. Reuse the existing codecs instead of introducing another conversion utility.

## Required invariants

Keep validation at construction/assignment, never as a side effect of sending or serializing an already constructed model. Keep readOnly/writeOnly direction rules, aliases, optional versus explicit null, repeated and reserved query values, security precedence, cookie conflict handling, schema DTO reuse across media, and streaming multipart bodies. PSR-7 remains responsible for HTTP message validity. No benchmark is rerun until the corrected dispatch paths have behavioral coverage.


Ownership correction during review: the hydration loop stays in DTO. Model exposes only the pre-hydration validation hook, not a constructor/hydration orchestrator. Merely moving a mixed block to Model does not separate responsibilities.


## Corrections implemented after this review

- ApiClient delegates separate input construction and URL assembly to the existing builders. Typed inputs are kept intact until their own serializer is called; one RequestInput is created.
- Query, header and cookie types own their output. Param extracts only its declared names, preserving numeric names. The existing codecs remain shared with legacy input arrays.
- DTOs own request JSON output; operation codecs adapt shared schema fields for form/multipart. FormBody's string conversion is the actual form-send path. Referenced schemas keep one DTO even across different media types.
- The generator no longer renders a combined class to discard it. It emits location metadata only on the owning input type in separate mode; inline FormBody formats are computed/emitted once. Legacy operation metadata and shared-schema operation encoding remain available where required.
- Media classification is cached per immutable operation; model validity is never cached or rechecked during sending.
- Raw construction validation is delegated to Model. DTO retains its hydration loop. The raw JSON Schema check and the post-hydration model check are retained: their representations differ, so this review does not justify deleting either.

Behavioral verification before benchmarks: 751 runtime tests / 2,735 assertions, PHPStan max, the runtime's real HTTP/32 MiB streaming checks, and 831 paired generator tests / 4,913 assertions. Tests invoke the actual send path with serializer overrides, check numeric wire names, content-encoded headers/query/cookies, security precedence and request-direction schema DTO reuse. Full final CI and remeasurement follow on the PRs.


Completed measurement: [all reports and raw evidence](https://github.com/sdk-generator/sdk-generator/blob/4ebf851ac5ac9efe8520183b4ec167cc45647168/benchmark/inputs/results/2026-12-08-owned-serialization/REPORT.md). The large isolated regression is removed; the report retains the Stripe cold-start observation and the existing empty-DTO/global-rule limits. Public Model constructors have not been redesigned.

## Legacy inputs removed

After this review the combined inputs were removed altogether ([D27](DECISIONS.md#d27-one-way-to-execute-an-operation)): the generator emits only the separate input classes, operation metadata no longer repeats query, header and cookie serialization, and `executeInputs()` is the only generated entry point. Findings 3, 5 and 6 and the `OPERATION_FIELDS` observation no longer apply.
