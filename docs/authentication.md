# Authentication per SDK and per operation

Use [Client Credentials](usage.md#connections-and-accounts) for service accounts. Create separate providers for separate accounts or token audiences. A named server has its own connector, so define its credentials there too.

For operations with alternatives, name the schemes on the connector and declare the accepted combinations on the operation.

```php
use SDKClient\Authentication\{ApiKey, Bearer, Security};
use SDKClient\Methods;
use SDKRuntime\Connector;

DirectorySDK::connect(new Connector(
    'https://directory.example.com',
    security: new Security([
        'oauth' => new Bearer($tokens),
        'tenant' => ApiKey::header('X-Tenant-Key', $key),
    ]),
));

// Inside a resource method
return self::call(Methods::GET, '/me', [200 => User::class], requirements: [
    ['oauth' => ['users.read'], 'tenant' => []],
    ['tenant' => []],
]);
```

The first alternative needs both schemes. The second accepts the key alone. The client selects an available combination before sending. Supply concrete scopes. The resource server decides access when granted scopes are unknown. An HTTP rejection does not trigger a fallback to another credential set.

Use `auth: []` for a public call. Avoid putting credentials in ordinary headers, query fields or cookies. Explicit values are part of the message. An injected transport receives the authenticated request.

Use a `TokenProvider` for user sessions managed by your application. The [migration guide](MIGRATING.md) lists the earlier authentication APIs that require an external provider.
