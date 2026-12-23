# Validate the request you send

Hydration maps names and types. PHP checks assignments as you edit the object. Request rules run when the operation prepares the final payload, headers, path, query and cookies.

```php
use SDKRuntime\Attributes\{Format, Range, RequestOnly, Required, ResponseOnly, Wire};
use SDKRuntime\Models\DTO;

final class Account extends DTO
{
    #[ResponseOnly]
    public int $id;

    #[Required, Wire('contact-email'), Format('email')]
    public string $email;

    #[Range(min: 0, multipleOf: 5)]
    public int $minutes;

    #[RequestOnly]
    public string $password;
}

$account = Account::hydrate((object) ['id' => 8, 'contact-email' => 'ana@example.com']);
$account->minutes = 10;
$payload = $account->payload();
```

The outgoing object contains `contact-email` and `minutes`. A server-supplied password is ignored. The server ID stays on the DTO. A value of 12 for minutes raises `SDKRuntime\Models\ValidationException` during preparation.

An uninitialized property is absent. A nullable DTO property with no constraints can send an explicit JSON `null`, including when it has a `Wire` alias. When a field is required or has a validator, add `#[NullableField]` to allow a present null. Parameter objects omit null values.

```php
use SDKRuntime\Attributes\{NullableField, Required};
use SDKRuntime\Models\DTO;

final class UpdateContact extends DTO
{
    #[Required, NullableField]
    public ?string $phone;
}

$update = new UpdateContact();
$update->phone = null;
$payload = $update->payload(); // {"phone":null}
```

Omit the assignment and `payload()` reports the missing required field. To keep undeclared JSON keys, use one `#[AdditionalProperties]` property typed as a concrete `TypedMap`. Extra keys cannot overwrite declared wire names.

For a cross-field constraint, apply a class-level JSON Schema. To require distinct tags in a list, use `#[Schema('{"properties":{"tags":{"uniqueItems":true}}}')]`. The schema sees the final wire names. Schema format checks are disabled. Put `#[Format('email')]` on the property to check its format. Unknown format names have no effect. See the [attribute reference](PUBLIC_API.md#attributes).

## Tagged objects in a collection

When the same resource may appear as an active or deleted record, a missing tag can select a branch explicitly. Put the selector on the collection's element type to use it for both root and nested lists.

```php
use SDKRuntime\Attributes\Discriminator;
use TypedArray\TypedCollection;

final class Customers extends TypedCollection
{
    #[Discriminator('deleted', ['true' => DeletedCustomer::class], whenMissing: Customer::class)]
    protected Customer|DeletedCustomer $type;
}
```

Declare `public true $deleted` on DeletedCustomer. Boolean tags use the keys `'true'` and `'false'`. An explicit null or an unknown value never takes the missing branch. A mapping entry may itself be a Discriminator to select first by resource kind and then by deletion state. A selector on a DTO property takes precedence over the collection's default.
