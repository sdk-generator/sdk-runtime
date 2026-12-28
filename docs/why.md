# One runtime for independent integrations

A checkout may read inventory, charge a card and arrange delivery. Each service has its own credentials, response types and failure modes. A team using SDK Runtime learns one way to express all three operations. Each SDK supplies its own resource classes and a separate connector.

```php
use SDKClient\Authentication\Bearer;
use SDKRuntime\Connector;

InventorySDK::connect(new Connector('https://stock.example.com'));
BillingSDK::connect(new Connector('https://payments.example.com', auth: [new Bearer($token)]));
```

The two SDK bases each use the `ApiClient` trait. Changing billing credentials leaves inventory alone. A sandbox request can supply a connector for that call while a worker continues using the production default. See [connections and accounts](usage.md#connections-and-accounts).

## Why a DTO helps

A property such as `$order->customer->email` gives the IDE a declared type and gives the reader a name to follow. A wire alias such as `customer-email` belongs beside the property. The caller can edit a nested field directly. When an operation prepares that object for sending, the runtime applies the wire names and checks the final values, including changes made after hydration.

PHP checks native property types. [Attributes](validation.md) describe additional requirements. In SDK Runtime 5, you can read [new JSON fields](validation.md#extra-response-fields) as soon as the API returns them, even before you update your DTO. Object size depends on the fields and collection shape. For a large feed, processing one record at a time can avoid retaining the whole list.

## What the integrations share

Composer installs one compatible copy of each common library in the application. SDK Client implements HTTP and formats, Typed Array handles collection types and SDK Runtime maps each operation to PHP values. The same arrangement works for a [hand-written integration](writing-an-sdk-by-hand.md). Generation is optional.

## What it costs to read and update a record

The measurements below compare versions 4.0.0 and 3.0.0. They predate the changes to payloads in 5.0.0.

The benchmark integration reads a user with a GET, edits three nested fields and sends the result with a POST. The two calls include decoding both responses, selecting the right classes from discriminators and preparing the outgoing JSON.

```php
$user = TestApi::getById(1);
$user->profile->firstName = 'David';
$user->profile->address->city = 'Valencia';
$user->pet[0]->name = 'Klaus';
$updated = WriterApi::submit($user, null);
```

In a local HTTP benchmark on PHP 8.4 with OPcache, that full cycle took **237 µs** on SDK Runtime 4.0.0 and **416 µs** on 3.0.0. Client CPU time fell from 346 to 180 µs and the additional PHP memory peak fell from 28.3 to 19.0 KiB. Both clients reused a connection. A remote API adds its own processing and network time.

The production dependencies also changed. A fresh consumer installed about **1.63 MB** with 4.0.0 and **2.77 MB** with 3.0.0. The native cURL client still uses PSR-7 messages and streams. It does not need the Guzzle HTTP client.

The trade-off depends on the response. A 350 kB document with one long string stayed in the client's memory buffer. The warm call finished sooner, but its PHP peak grew by about 339 KiB. For large exports, use [streaming or a download](transport.md#downloads) when you can process the response incrementally.

[See the workloads, first calls, alternating accounts and measurement limits](performance.md).
