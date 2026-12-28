# Migrating a 3.x SDK to 4.x

This guide is for authors porting a hand-written integration. Existing generated SDKs stay on [3.x](https://github.com/sdk-generator/sdk-runtime/tree/v3.0.0/docs). The next generator will produce separate SDKs targeting the 4.x API directly.

| In 3.x | In 4.x |
| --- | --- |
| `SDKGenerator\Runtime` base client, Configuration, Operation | `SDKRuntime\ApiClient` trait on one base per SDK, a Connector and protected static `call()` |
| Named servers, URL variables | Separate connectors, typed UriParams and per-call server or connector selection |
| DTO factories, hydration helpers and wire tables | Editable public properties, `DTO::hydrate()`, attributes and `payload()` |
| Map and legacy typed lists | TypedMap, TypedCollection or TypedArray with a native `$type` |
| Combined schemas and union wrappers | Native types, `Discriminator` for branch selection and [property attributes](validation.md) for request constraints |
| Parameter options | Typed parameter classes, repeated names, bracketed objects and explicit CSV names |
| HTTP response wrappers | Status and media mappings, onResponse, ApiException and raw PSR-7 streams |
| Guzzle-specific transport options | SDK Client policies or an injected PSR-18 transport |

## Check before switching

- Verify request-only and response-only fields, explicit nulls, omitted properties, root collections, unknown keys and invalid inputs. Use [request validation](validation.md) and [format selection](FORMATS.md). Direct `json_encode($dto)` bypasses payload preparation.
- [Client Credentials](authentication.md) is built in. Keep authorization-code and PKCE flows, login redirects, refresh-token persistence, OpenID discovery and ID-token verification with the identity provider or application. Supply access tokens through a TokenProvider. The old password and implicit grant helpers have no direct equivalent.
- Rebuild scope strings in the SDK operation from the original argument before encoding the URL. Resolve customer or account identity from the application session. The client receives the final scopes. See [permissions per operation](authentication.md).
- Check every custom parameter style. Label, matrix, reserved expansion, alternative delimiters and per-parameter content encoding need explicit handling in the integration. A typed response header reads a scalar. Use the original response for repeated headers.
- Review proxy settings, timeouts, certificate configuration, redirect targets and replay safety on the chosen [transport](transport.md). Test against a sandbox before changing production dependencies.
