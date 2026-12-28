# SDK Runtime

**One runtime to call them all**

Build PHP integrations around the parts that make each API different. Define the operations, the data you exchange and the rules those data must satisfy. Reuse the same way of handling requests, authentication, error responses and downloads across your clients.

Each integration can have its own servers, credentials and retry settings. An order service and a billing service can run side by side in the same process. Your application can also select a different account for one call without changing the default connection.

> SDK Runtime 4 uses a new API. Existing SDKs built for 3.x should keep their current dependencies. See the [3.0.0 documentation](https://github.com/sdk-generator/sdk-runtime/tree/v3.0.0) for the earlier API.

[Why SDK Runtime](docs/why.md) · [Guides](docs/README.md) · [Migration](docs/MIGRATING.md) · [Changes](CHANGELOG.md) · [MIT license](LICENSE)

## Install

```sh
composer require "sdk-generator/sdk-runtime:^4.0"
```

You need PHP 8.4 or later and `ext-curl`. Composer installs [SDK Client](https://packagist.org/packages/sdk-generator/sdk-client) and [Typed Array](https://packagist.org/packages/sdk-generator/typed-array). Enable `ext-simplexml` for XML objects or install `symfony/yaml` for YAML. See [supported formats](docs/FORMATS.md).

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

**Unreleased.** If the API uses a fixed tag such as `"object":"card"`, declare it once on the DTO. The runtime can [use the tag to select a class](docs/validation.md#fixed-fields-and-unions) and include it in the outgoing payload.

**Unreleased.** Read [new JSON fields](docs/validation.md#extra-response-fields) directly, for example `$payment->settlementAmount->value`. When you reuse a DTO in a request, `payload()` includes those fields. Remove any you want to omit with `unset()`.

Use [`#[Length(max: 10)]`](docs/validation.md#length) on a collection to limit the number of entries when sending a request.

## Performance

A local HTTP benchmark measured a complete GET, nested edit and POST in **237 µs** on SDK Runtime 4.0.0, compared with **416 µs** on 3.0.0. Both clients were warm, running PHP 8.4 with OPcache. The additional PHP peak was 19.0 KiB and 28.3 KiB respectively. Large buffered documents can cost more memory. [See the measurements and their limits](docs/performance.md).

## Dependencies

[SDK Client](https://github.com/sdk-generator/sdk-client) handles HTTP, authentication, response policies, streaming and media formats. [Typed Array](https://github.com/sdk-generator/typed-array) provides collections with native PHP element types. The runtime maps API contracts to those libraries. You can write the integration by hand. [SDK Generator](https://github.com/sdk-generator/sdk-generator) is a separate development tool.

## Run the checks

For development, enable SimpleXML and include the test tools. Run these commands from the runtime root.

```sh
composer install
php vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result tests
php vendor/bin/phpstan analyse --memory-limit=768M
php vendor/bin/phpstan analyse --level=8 --memory-limit=768M tests
```

The local HTTP demo uses `php -S 127.0.0.1:8084 api.php` in one terminal and `php test.php 1` in another. The demo and test servers are excluded from the distribution archive.
