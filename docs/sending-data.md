# Sending data

How the values you pass end up in the request. The SDK knows from the API's specification where each value goes and how to write it; you only provide the values.

## Where values travel

| Location | In the method | Example |
| --- | --- | --- |
| Path | A scalar argument or a `PathParams` instance | `getById(7)` → `/users/7` |
| Query string | The `$query` argument | `new Params\Query\Users\ById\Get(verbose: true)` → `?verbose=true` |
| Header | The `$headers` argument | `new Headers\Items\Post(XTrace: 'abc')` → `X-Trace: abc` |
| Cookie | The `$cookies` argument | `new Params\Cookie\Items\Get(theme: 'dark')` → `Cookie: theme=dark` |
| Body | The `$body` argument | `post($newUser)` |

Each place has its own argument, in that order: path values, `$body`, `$query`, `$headers`, `$cookies`. Each parameter class is named after the route and the verb, and takes its values as named arguments; an argument you leave out is not sent:

```php
$items->post(
    $form,                                               // the request body
    new Params\Query\Items\Post(name: 'q'),              // query string
    new Headers\Items\Post(XTrace: 'abc'),               // header
);
$items->get(headers: new Headers\Items\Get(XTrace: 'abc'));
```

A parameter whose schema lists its allowed values is an enum in the SDK (sdk-generator 1.5 and later): `getByState(StateEnum::Open)`, `new Params\Query\Items\Get(sort: SortEnum::Desc)`. The request carries the case's value (`open`, `desc`), in the path, query string, headers and cookies alike, and a list of enum cases is sent as the list of their values. Older SDKs type these as plain strings or integers, and that keeps working.

Properties you do not set are not sent. Names that are not valid PHP identifiers are mapped (`X-Trace` is `XTrace`, `city-name` is `cityName`, with `#[Wire('X-Trace')]` on the property); the wire name never changes.

Everything is percent-encoded for you. Lists and objects in the query, path or headers are written in the style the API declares (comma-separated, space- or pipe-delimited, `deepObject`, label, matrix…); a list or object without a declared style is rejected instead of guessed.

## Bodies

| The API says | You pass | Sent as |
| --- | --- | --- |
| `application/json` | A model (or a list, map or scalar the API declares) | JSON |
| `application/x-www-form-urlencoded` | A `FormBody` or the DTO named by the operation | `a=1&b=2` |
| `multipart/form-data` | A model; files as `UploadedFileInterface` | Multipart |
| `text/plain`, `application/octet-stream`, other raw media | A `string`, or any readable PSR-7 `StreamInterface` | The bytes as they are |

The client serializes a body model using the fields you assigned. For a native input such as a root JSON list, the runtime applies the operation's body rules before dispatch. When the body is optional, call the method without it. [Validation](validation.md)

### Uploading a file

A file field accepts any PSR-7 `UploadedFileInterface` (Guzzle's `UploadedFile`, or your framework's):

```php
use GuzzleHttp\Psr7\{UploadedFile, Utils};

$form = new DTOs\Form();
$form->name = 'Ada';
$form->file = new UploadedFile(Utils::streamFor(fopen('avatar.png', 'r')), filesize('avatar.png'), UPLOAD_ERR_OK, 'avatar.png', 'image/png');

$items->post($form);
```

The file's own name and type are used (when its type conflicts with what the API declares, the call throws). A file's stream must be readable and seekable, and the same stream cannot back two parts. A field may also take a plain `string` of bytes.

### Large bodies

A raw body may be any readable stream, including one that cannot be rewound (a pipe, a socket). It is sent once and is never retried or replayed after a redirect or a `401`. Multipart file streams must be seekable.

## Cookies

Cookies reach the server from three places, merged into one `Cookie` header:

1. A `Cookie` header in `Configuration::$headers` (for example `locale=es`);
2. cookie parameters (`new Params\Cookie\Items\Get(theme: 'dark')`);
3. an API key that the API places in a cookie.

```
Cookie: locale=es; enabled=true; theme=dark; session=tok
```

The same cookie name with two different values throws `UnexpectedValueException: Conflicting values for request cookie …`. Cookies set by the server (`Set-Cookie`) are not stored; read them with `lastResponse()->headers->cookies()` ([Responses](responses.md#headers)).

## Empty, omitted and null

| You do | The wire gets |
| --- | --- |
| Leave a property unset | Nothing |
| Set a nullable property to `null` | JSON bodies carry `null`; query, form and multipart values are left out |
| Set an empty string, `0` or `false` | That value, as written (`false` is sent as `false`) |
| Pass `null` for a nullable JSON body | JSON `null` |
| Omit an optional body | No body |
