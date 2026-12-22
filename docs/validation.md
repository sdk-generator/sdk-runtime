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

An uninitialized property is absent. Use `#[NullableField]` with a nullable PHP type for an explicit JSON null. Add `#[Required]` to require its presence. To keep undeclared JSON keys, use one `#[AdditionalProperties]` property typed as a concrete `TypedMap`. Extra keys cannot overwrite declared wire names.

For a cross-field constraint, apply a class-level JSON Schema. To require distinct tags in a list, use `#[Schema('{"properties":{"tags":{"uniqueItems":true}}}')]`. The schema sees the final wire names. See the [attribute reference](PUBLIC_API.md#attributes).
