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

Omit the assignment and `payload()` reports the missing required field.

Use `#[Format('email')]` on a property to check its format. Unknown format names have no effect. See the [attribute reference](PUBLIC_API.md#attributes).

## Length

**Unreleased.** Use the same attribute for text, collections and plain objects.

```php
use SDKRuntime\Attributes\Length;
use SDKRuntime\Models\DTO;
use TypedArray\StringArray;

final class Message extends DTO
{
    #[Length(min: 1, max: 80)]
    public string $subject;

    #[Length(max: 10)]
    public StringArray $categories;

    #[Length(min: 1)]
    public \stdClass $metadata;
}
```

`Length` counts UTF-8 characters in text, entries in arrays and `Countable` objects, and keys in a `stdClass`. The limit applies to the whole collection. For example, ten equal category names count as ten entries. Enforce uniqueness and cross-field constraints in your integration if the API requires them.

## Extra response fields

**Unreleased.** If the API adds a JSON field, you can read and edit it immediately. `DTO` uses `#[AllowDynamicProperties]`, so each nested DTO keeps its own extra fields as public properties. Declared fields still use their PHP types. An undeclared object keeps its decoded `stdClass` shape.

```php
use SDKRuntime\Models\DTO;

final class Payment extends DTO
{
    public string $id;
}

$payment = Payment::hydrate((object) [
    'id' => 'p1',
    'settlementAmount' => (object) ['value' => '10.00'],
]);

$payment->settlementAmount->value = '11.00';
$body = $payment->payload(); // {"id":"p1","settlementAmount":{"value":"11.00"}}

unset($payment->settlementAmount);
$update = $payment->payload(); // {"id":"p1"}
```

**Reusing a response sends its extra fields.** If an endpoint accepts only a few fields, build its request DTO from those values. Use `property_exists()` to distinguish an explicit `null` from an absent key.

`#[Wire]` determines the input key. A second key matching the PHP property name cannot overwrite the mapped value. `#[RequestOnly]` and `#[ResponseOnly]` still apply. Use `payload()` for requests because direct `json_encode($payment)` includes public properties without applying these rules.

Use a concrete `TypedMap` for a declared field that contains a dictionary. Unknown JSON keys stay on their parent DTO. XML still rejects unmapped elements.

## Fixed fields and unions

**Unreleased.** Attach `#[Wire]` to a public DTO constant when an API field always has the same string, integer or boolean value. The name in `Wire` is the external key.

```php
use SDKRuntime\Attributes\{Discriminator, Wire};
use SDKRuntime\Models\DTO;

final class Card extends DTO
{
    #[Wire('object')]
    public const string OBJECT = 'card';
}

final class BankAccount extends DTO
{
    #[Wire('object')]
    public const string OBJECT = 'bank_account';
}

final class Charge extends DTO
{
    #[Discriminator('object')]
    public BankAccount|Card $source;
}

$charge = Charge::hydrate((object) ['source' => (object) ['object' => 'card']]);
$charge->source instanceof Card;                    // true
$charge->payload()->source->object === Card::OBJECT; // true
```

Direct hydration accepts a partial object that omits a fixed field. A supplied value must match the constant in both type and value. `payload()` always includes the field. Use a property when omission matters. Constants without `#[Wire]` stay out of the payload.

The short discriminator form needs a distinct tag on each DTO in the union. An unknown or missing tag cannot select a class. Use an explicit map when two classes share a tag or the API defines a fallback.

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
