# Using an SDK

> This guide covers the 3.x runtime and SDKs generated for it. For the published 2.1.0 API, see the [2.1.0 documentation](https://github.com/sdk-generator/sdk-runtime/tree/v2.1.0/docs).

## Calling operations

Each route becomes a method. A single scalar path parameter is a method argument. Multiple path parameters travel in a `PathParams` instance with named arguments. Query, headers and cookies each have their own parameter class. The operation signature gives the body type the API accepts.

```php
$users = $client->resource(Users::class);

$user = $users->getById(7);                       // GET /users/7

$user = $users->getById(7, new Params\Query\Users\ById\Get(verbose: true)); // GET /users/7?verbose=true

$new = new DTOs\NewUser();
$new->name = 'Ada';
$created = $users->post($new);                    // POST /users, JSON body
```

The method name follows the route. `GET /users/{id}` becomes `getById` and `POST /users` becomes `post`. The doc comment shows the HTTP route and the API's `operationId`.

This Wikimedia SDK path group supplies both language placeholders.

```php
use WikimediaSDK\PathParams\Transform\ListResource\Pair\ByFrom\ByTo;

$path = new ByTo(from: 'en', to: 'es');
$path->toArray(); // ['from' => 'en', 'to' => 'es']
```

## Models

`Model` is the base for typed fields and their rules. A JSON model extends `DTO`, which adds JSON hydration and serialization. A URL-encoded body extends `FormBody` and accepts typed PHP values. The SDK's body argument tells you which class to construct.

```php
$user->id;                  // int
$user->name;                // string
$user->nickname;            // ?string (the API allows null)
$user->role;                // backed enum, e.g. RoleEnum::Admin
$user->labels;              // typed collection (StringCollection)
$user->profile;             // nested model
```

Rules that surprise people:

- **Properties start uninitialized.** Reading one that was never set (required or not) throws `Error`. Test with `isset($model->nickname)`, or read only what the API always returns.
- **Unknown fields in an answer are ignored.** If the API adds a field its schema does not declare, clients generated before still work. A model you build by hand from JSON (`new NewUser((object) [...])`) rejects fields it does not declare. See [Unknown properties](#unknown-properties).
- **Dates and times are strings.** A `date-time` field is a `string` in the model; formats can be checked (see [Validation](validation.md#formats)) but are never converted to `DateTimeImmutable`.
- **Models know their own rules.** Assignment runs property hooks. Call `$model->validate()` to check required fields, declared rules and nested models or collections. To check a JSON model in a particular direction, call `validateForRequest()` or `validateForResponse()`.

### Creating and reading models

```php
$new = new DTOs\NewUser();                      // set properties one by one
$new->name = 'Ada';

$new = new DTOs\NewUser((object) ['name' => 'Ada']);   // or from decoded JSON

$user = DTOs\User::fromValue($decodedJsonObject);      // same, static form

json_encode($new);                              // {"name":"Ada"}
(string) $new;                                  // same text
$new->validate();                               // throws if invalid
```

### JSON and form inputs

This small example uses the runtime classes an SDK builds on. The DTO reads a wire name from decoded JSON. The form body accepts an enum case of its declared PHP type.

```php
use SDKGenerator\Runtime\{DTO, FormBody, Wire};

final class Profile extends DTO
{
    protected const array REQUIRED_FIELDS = ['displayName'];
    protected const array VALIDATION = ['displayName' => ['minLength' => 1]];

    #[Wire('display-name')]
    public string $displayName {
        set {
            $this->assigning('displayName', $value);
            $this->displayName = $value;
        }
    }
}

enum Contact: string
{
    case Email = 'email';
}

final class PreferencesForm extends FormBody
{
    protected const array REQUIRED_FIELDS = ['contact'];

    public Contact $contact;
}

$profile = new Profile((object) ['display-name' => 'Ada']);
$profile->validateForRequest();
echo $profile->toJsonForRequest(); // {"display-name":"Ada"}

$form = new PreferencesForm(contact: Contact::Email);
echo (string) $form; // contact=email
```

### Field names

A property is called like its field in the API, also when that is a word PHP reserves: PHP takes `$object`, `$class`, `$private` or `$empty` as property names, so they are not renamed.

```php
$charge->object;      // "charge"
$listing->private;    // true
```

Only a name that cannot be a PHP identifier gets another one: dashes, dots, spaces or a leading digit are removed and the next letter is upper case. The property then carries its name on the wire in a `Wire` attribute, which the SDK uses to read and send it:

```php
#[\SDKGenerator\Runtime\Wire('display-name')]
public string $displayName;

#[\SDKGenerator\Runtime\Wire('X-Request-Id')]   // a header
public ?string $XRequestId;
```

You write `$user->displayName`; the JSON says `display-name`. When building a model from decoded JSON, use the API's names (`(object) ['display-name' => 'Ada']`); with named arguments (query, headers, cookies, path), use the PHP names (`XRequestId: 'abc'`).

### Read-only and write-only fields

The request serializer omits `readOnly` fields. Response models can omit `writeOnly` fields. When you need to check either direction, call `validateForRequest()` or `validateForResponse()` explicitly. Reading a response checks whether its values can be decoded into the declared PHP types. [Validation](validation.md)

### Collections and maps

| Class | Use | Example |
| --- | --- | --- |
| `\TypedArray\TypedArray` (generated subclasses, or the library's `StringArray`, `IntegerArray`...) | List of one type, checked on every write | `new \TypedArray\StringArray(['a'])`, `->append('b')`, `count()`, `foreach` |
| `Map` | String-keyed dictionary of one type | `$map['key'] = $value`, `->getArrayCopy()` |

Adding a wrong type throws `TypeError`. A collection rule throws `\TypedArray\RuleViolation`. Call `$list->validateContents()` to check the item types and rules of a response list explicitly.

### One-of and any-of

When a schema is `oneOf` or `anyOf`, the SDK uses `OneOf`/`AnyOf` wrappers. `Pet::fromValue($json)` picks the matching variant by the discriminator (or by shape), and `matchedVariants()` lists what matched. An unknown or missing discriminator value throws.

### Clearing a field

Some APIs take an empty string to clear a field: their spec says the field is a value *or* `""` (`anyOf: [{type: string, maxLength: 150}, {type: string, enum: [""]}]`). The generated property is then the value's type or `Clear`, with no union class in between:

```php
use SDKGenerator\Runtime\Clear;

// public string|Clear $business_name;  (maxLength 150)
// public CustomersAddressDTO|Clear $address;
$body->business_name = 'ACME Ltd';     // checked against maxLength
$body->business_name = Clear::Value;   // sent as business_name= (or "" in JSON): the API empties it
$body->address = Clear::Value;         // the address is removed

if ($customer->business_name === Clear::Value) {
    // the API answered "" for it
}
```

`Clear::Value` is never checked against the field's own rules (its `maxLength`, its object shape): it is not a value of the field, it is an order to empty it.

## Errors

Every failure is a standard PHP exception, so you can catch as broadly or narrowly as you like.

| Exception | When | Useful members |
| --- | --- | --- |
| `SDKGenerator\Runtime\ApiException` | The API answered with a status the operation does not declare as success (4xx, 5xx…). | `$e->getCode()` (status), `$e->response->status/headers/body`, `$e->payload` (decoded error when documented), `$e->error` |
| `SDKGenerator\Runtime\InvalidResponseException` | The API answered with a success status but a body that does not fit what the operation declares: empty, not JSON, a value of the wrong PHP type, an enum value the schema does not list. A rule such as a length, a pattern or a required field is not checked on an answer ([Validation](validation.md)). Extends `UnexpectedValueException`. | `$e->response` (raw), `$e->getPrevious()` (the original failure) |
| `UnexpectedValueException` | A request model does not match its schema (missing required field, wrong scalar type, broken rule), or the response media type is not declared. | message names the model and field |
| `InvalidArgumentException` | You passed something the SDK cannot send (unknown property, bad parameter, bad server variable). A field an answer has and the schema does not declare is ignored, not an error. | |
| `ValueError` | You assigned a value that is not one of an enum's cases. | |
| `TypeError` | A typed collection received the wrong item type. | |
| `SDKGenerator\Runtime\Transport\RedirectException` | A redirect policy refused a redirect (downgrade, too many, cross-origin). | `$e->response` |
| `SDKGenerator\Runtime\Security\OAuth2Exception` / `ReauthorizationRequiredException` | Token endpoint failure / the user must sign in again. | `isRejection()` |
| PSR-18 exceptions | Network failure. Never wrapped. | |

```php
use SDKGenerator\Runtime\ApiException;

try {
    $user = $users->getById(99);
} catch (ApiException $e) {
    if ($e->getCode() === 404) {
        // not found
    }
    $body = $e->response->body;     // raw text, always available
    $error = $e->payload;           // decoded error model, or null
}
```

`ApiException` always keeps the raw response, even when the error body could not be decoded.

## Unknown properties

When the API answers with a field the SDK's schema does not declare, the field is ignored: an API that adds a field never breaks a client generated before it. What you send is strict: a model built by hand from JSON rejects a field it does not declare (`InvalidArgumentException: Unknown JSON property …`). For schemas allowing additional properties, use their wire names with `getAdditionalProperty($name)` and `setAdditionalProperty($name, $value)`. `additionalProperties()` returns all of them. A JSON object can contain both a declared wire name such as `display-name` and an additional wire name such as `displayName`. The declared field is still accessed through `$model->displayName`.

## Response metadata

After a call, `lastResponse()` returns the status and headers of the last response **received by that same client or resource instance**:

```php
$users = $client->resource(Users::class);
$users->getById(7);

$info = $users->lastResponse();      // null before the first request
$info->status;                       // 200
$info->operation;                    // "GET /users/{id}"
$info->headers->get('X-Rate-Limit'); // int when the operation declares it, else string
```

Clients are synchronous. Reuse one client for sequential calls; do not share one instance between concurrent tasks (fibers, workers), because `lastResponse()` belongs to the instance.

A client and its resources each keep their own `lastResponse()`: calling through `$users` does not update `$client->lastResponse()`. See [Responses](responses.md#headers).
