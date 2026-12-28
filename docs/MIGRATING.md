# Migrating to SDK Runtime 5

For an installed SDK, upgrade the SDK package and let Composer select its runtime. For hand-written integrations, require `sdk-generator/sdk-runtime:^5.0` and review what each operation sends.

## From 4.x

- Extra keys now become public DTO properties. When sending a response back, remove fields the destination must not receive or construct a separate request DTO with only the allowed fields. Remove the old `AdditionalProperties` map. Explicit typed dictionaries still use `TypedMap`.
- Replace `#[Items(max: 10)]` with `#[Length(max: 10)]`. Check uniqueness and cross-field dependencies in your integration. The whole-object `Schema` attribute and the `Rule` marker have been removed. Custom property validators implement `Validator`.
- Keep existing explicit discriminator mappings or declare a [fixed wire field](validation.md#fixed-fields-and-unions) on each union member with a distinct value.
- Check parameter assignments against the declared PHP types. Parameters now live directly on the object.

```php
use SDKRuntime\Models\DTO;

final class Contact extends DTO
{
    public string $name;
}

$contact = Contact::hydrate((object) ['name' => 'Ana', 'internalId' => 42]);
$contact->name = 'Anna';
unset($contact->internalId);
$body = $contact->payload(); // {"name":"Anna"}
```

## From 3.x

The client design introduced in [4.0.0](https://github.com/sdk-generator/sdk-runtime/tree/v4.0.0/docs) also applies to 5.x.

| In 3.x | In 5.x |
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
