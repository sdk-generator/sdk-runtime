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

The first alternative needs both schemes. The second accepts the key alone. The client selects an available combination before sending. Scopes may contain path parameters. The resource server decides access when granted scopes are unknown. An HTTP rejection does not trigger a fallback to another credential set.

For a project-specific permission, use the same wire name in the path and the scope. The operation prepares and validates the parameter once.

```php
return self::call(Methods::GET, '/{projectKey}/categories', [200 => Categories::class],
    path: new \SDKRuntime\Request\UriParams(['projectKey' => $projectKey]),
    requirements: [
        ['oauth' => ['view_products:{projectKey}']],
        ['oauth' => ['view_categories:{projectKey}']],
    ],
);
```

With a project key of `shop/eu`, the path contains `shop%2Feu` and the second alternative requires `view_categories:shop/eu`. The two alternatives remain independent. Identity values that the route does not supply must come from the integration. A missing variable remains literal and cannot match a concrete grant. Do not infer a customer identity from an order ID.

Use `auth: []` for a public call. Avoid putting credentials in ordinary headers, query fields or cookies. Explicit values are part of the message. An injected transport receives the authenticated request.

Use a `TokenProvider` for user sessions managed by your application. The [migration guide](MIGRATING.md) lists the earlier authentication APIs that require an external provider.
