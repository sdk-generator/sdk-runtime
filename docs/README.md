# sdk-runtime documentation

sdk-runtime is a PHP library for executing API calls. It provides transport, authentication, validation, errors, retries and streaming for both hand-written clients and generated SDKs.

Pick your starting point.

| You are… | Read |
| --- | --- |
| Using a generated SDK | [Getting started](getting-started.md), then [Using an SDK](using-an-sdk.md) |
| Writing an API client by hand | [Writing an API client by hand](writing-an-sdk-by-hand.md) |
| Passing parameters, uploading files, cookies | [Sending data](sending-data.md) |
| Authenticating | [Authentication](authentication.md) |
| Tuning HTTP behavior (timeouts, retries, proxies, servers) | [Transport and servers](transport.md) |
| Reading responses (errors, headers, files, streams) | [Responses](responses.md) |
| Looking up validation rules and formats | [Validation](validation.md) |
| Writing or changing a generator | [Operation metadata](operation-metadata.md) |
| Decoding an error message | [Troubleshooting](troubleshooting.md) |
| Looking for a class or method | [API reference](api-reference.md) |
| Wondering what may change between versions | [Public API and versioning](PUBLIC_API.md) |
| Moving to another runtime major | [Migrating](MIGRATING.md) |
| Wondering why it is designed this way | [Design decisions](DECISIONS.md) |

## The model in one minute

```
generated SDK                       sdk-runtime
─────────────                       ───────────
Client  ── extends ──────────────►  ApiClient        sends operations
Resources\Users ── extends Client   (one per route group)
DTOs\User ── extends ────────────►  DTO              JSON models
A form body extends  ───────────►  FormBody         typed form fields
A path group extends  ──────────►  PathParams       typed path fields
Configuration ── extends ────────►  Configuration    connection options
```

Typed collections extend classes from the separate typed-array library. [typed-array](https://github.com/sdk-generator/typed-array)

- An explicit **client** owns its transport, credentials and server choice. Generated static facades use a shared connection configured by the SDK.
- A **resource** is a client scoped to one group of routes. `$client->resource(Users::class)` shares the client's transport and credentials.
- An **operation** is a small array that describes one HTTP call (method, path, types, rules). Generated resources hold one per route; the runtime executes it. SDK authors can also supply metadata in [a hand-written client](writing-an-sdk-by-hand.md).

## Conventions in these docs

- Examples use `Acme\Accounts` for a sample generated SDK. PokeAPI and Wikimedia examples use their generated class names.
- “Throws X” always means the exception class listed in [Errors](using-an-sdk.md#errors).
- Retry and redirect policies are opt-in. See [Migrating](MIGRATING.md) for major-version changes.

## Do you have a written specification?

Give sdk-generator your API specification to produce an installable Composer package with API-specific models and operations. The generated SDK uses sdk-runtime for API calls and typed-array for typed lists. [sdk-generator](https://github.com/sdk-generator/sdk-generator)
