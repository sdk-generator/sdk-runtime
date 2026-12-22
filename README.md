# SDK Runtime

**One runtime to call them all**

Build PHP integrations around the parts that make each API different. Define the operations, the data you exchange and the rules those data must satisfy. Reuse the same way of handling requests, authentication, error responses and downloads across your clients.

Each integration can have its own servers, credentials and retry settings. An order service and a billing service can run side by side in the same process. Your application can also select a different account for one call without changing the default connection.

> This branch contains the **4.x development API** for PHP 8.4+. SDKs written for 3.x need a migration. See the [3.0.0 documentation](https://github.com/sdk-generator/sdk-runtime/tree/v3.0.0) for the earlier API.

[Why SDK Runtime](docs/why.md) · [Guides](docs/README.md) · [Migration](docs/MIGRATING.md) · [Changes](CHANGELOG.md) · [MIT license](LICENSE)

## Write an integration

```php
<?php
declare(strict_types=1);

use SDKClient\Methods;
use SDKRuntime\{ApiClient, Connector};
use SDKRuntime\Attributes\{Required, Wire};
use SDKRuntime\Models\DTO;

require 'vendor/autoload.php';

final class User extends DTO
{
    #[Required, Wire('display-name')]
    public string $displayName;
}

abstract class DirectorySDK
{
    use ApiClient;
}

final class UsersApi extends DirectorySDK
{
    public static function getById(int $id, ?Connector $connector = null): User
    {
        return self::call(
            method: Methods::GET,
            uri: "/users/$id",
            responses: [200 => User::class],
            connector: $connector,
        ) ?? throw new UnexpectedValueException('Expected a user.');
    }

    public static function update(int $id, User $user): void
    {
        self::call(Methods::PUT, "/users/$id", [204 => null], body: $user);
    }
}

DirectorySDK::connect(new Connector('https://directory.example.com/v1'));
$user = UsersApi::getById(1);
$user->displayName = 'Ana';
UsersApi::update(1, $user);
```

The GET reads `/v1/users/1`. The update sends `{"display-name":"Ana"}`. You work with a mutable PHP object between calls. The runtime validates the final request, including edits to nested objects, before the transport runs.

## Dependencies

[SDK Client](https://github.com/sdk-generator/sdk-client) handles HTTP, authentication, response policies, streaming and media formats. [Typed Array](https://github.com/sdk-generator/typed-array) provides collections with native PHP element types. The runtime maps API contracts to those libraries. You can write the integration by hand. [SDK Generator](https://github.com/sdk-generator/sdk-generator) is a separate development tool.

For this development branch use matching checkouts of `sdk-client` (0.2.x) and `typed-array` (2.x). The manifest currently requires development branches. A stable 3.x installation uses a different API.

## Run the checks

With matching dependencies installed and SimpleXML enabled, run these commands from the runtime root.

```sh
php vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result tests
php vendor/bin/phpstan analyse --memory-limit=768M
php vendor/bin/phpstan analyse --level=8 --memory-limit=768M tests
```

The local HTTP demo uses `php -S 127.0.0.1:8084 api.php` in one terminal and `php test.php 1` in another. The demo and test servers are excluded from the distribution archive.
