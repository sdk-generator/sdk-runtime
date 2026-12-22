# Write a PHP SDK by hand

Use the [quick start](../README.md#write-an-integration) for a complete read and update. Put the connector on the SDK base and keep each endpoint in a resource class. The following resource can share the same DirectorySDK connection and User DTO.

```php
use SDKClient\Methods;
use SDKRuntime\Attributes\Range;
use SDKRuntime\Request\QueryParams;
use TypedArray\TypedCollection;

final class Users extends TypedCollection
{
    protected User $type;
}

final class Page extends QueryParams
{
    #[Range(min: 1, max: 100)]
    public int $limit = 20;
}

final class DirectorySearch extends DirectorySDK
{
    public static function users(int $limit = 20): Users
    {
        return self::call(
            Methods::GET, '/users', [200 => Users::class],
            query: new Page(['limit' => $limit]),
        ) ?? throw new UnexpectedValueException('Expected a user list.');
    }
}
```

Calling `DirectorySearch::users(5)` requests `/users?limit=5` under the configured API base. A limit of zero fails before transport. Use [response mappings](FORMATS.md) for APIs that return multiple representations or a typed error.
