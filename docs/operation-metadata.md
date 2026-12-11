# Operation metadata

*For people who write or change a generator.* SDK users never touch this.

A generated resource method describes its HTTP call with a small array and hands it to the runtime:

```php
private const array GET_BY_ID = [
    'method'       => 'GET',
    'path'         => '/users/{id}',
    'responseType' => '\\Acme\\Accounts\\DTOs\\User',
];

public function getById(int $id, ?Params\Query\Users\ById\Get $query = null): DTOs\User
{
    /** @var DTOs\User $result */
    $result = $this->executeInputs(self::operation(self::GET_BY_ID), path: ['id' => $id], query: $query);
    return $result;
}
```

Only `method` and `path` are required. Every other key falls back to `Operation::DEFAULTS`, and a generator omits keys equal to their default so the output stays small. (`Operation::fromArray($spec)` turns the array into a validated, immutable `Operation`.) Generated code passes the constant through `self::operation(...)`, which builds the `Operation` once per resource class and route and reuses it on every call; the execute methods also accept the plain array.

## Executing

Two protected methods on `ApiClient` run an operation. Choose by what the method receives:

| Method | Use when |
| --- | --- |
| `executeInputs($op, array\|PathParams $path = [], mixed $body = Omitted::Value, ?QueryParams $query = null, ?Headers $headers = null, ?CookieParams $cookies = null)` | The generated method takes each location as its own argument. `$path` is an array of path values or a `PathParams` object; `$body` is left as `Omitted::Value` when the caller sent no body (JSON `null` is a body). |
| `executeOperation($op, RequestInput $input = new RequestInput())` | You already have the values split by where they travel: `new RequestInput(path: [...], query: [...], headers: [...], body: ..., bodyPresent: true)`. |

Each parameter object holds one location and exposes values under their wire names. Generated code calls `executeInputs()` with a path array or `PathParams` and its other inputs.

```php
public function post(DTOs\NewUser $body, ?Params\Query\Users\Post $query = null, ?Headers\Users\Post $headers = null): DTOs\User
{
    /** @var DTOs\User $result */
    $result = $this->executeInputs(self::operation(self::POST), body: $body, query: $query, headers: $headers);
    return $result;
}
```

## Keys

### Request

| Key | Default | Meaning |
| --- | --- | --- |
| `method`, `path` | required | HTTP method and path template (`/users/{id}`). |
| `label` | `"METHOD path"` | Name used in error messages. |
| `security` | `[]` | Alternatives (OR) of scheme names (AND), as `[['ApiKey' => []], ['Bearer' => []]]`. An empty entry means optional auth. |
| `validation` | `[]` | Legacy operation-level parameter rules. Generated parameter classes declare their own rules. |
| `requestBody` | `null` | `['type' => Class, 'nullable' => bool, 'required' => bool, 'rules' => [...], 'encoding' => 'json'\|'text'\|'binary']` |
| `requestMediaType` | `application/json` | Also `application/x-www-form-urlencoded`, `multipart/form-data`. |
| `bodySerialization` | `[]` | Form array fields → `multi`, `csv`, `ssv`, `tsv`, `pipes`, `deepObject`, `nested`, `form-object`, `form-object-explode`. |
| `bodyParts` | `[]` | Multipart parts → `contentType`, `filename`, `json`, `nested` (a field written as text parts `name[key][0]`). |
| `querySerialization` | `[]` | (For `executeOperation()` with plain arrays; a `QueryParams` class declares its own `SERIALIZATION`.) Query list/object names → wire format (`multi`, `csv`, `ssv`, `tsv`, `pipes`, `deepObject`, `nested`, `form-object`, `form-object-explode`). `deepObject` is one level of scalars; `nested` writes objects, lists and unions at any depth as `a[b][0][c]=v` (a list item by its index, null as nothing, 16 levels at most). |
| `queryAllowReserved` | `[]` | Query names that use reserved expansion. |
| `pathAllowReserved` | `[]` | Path parameters that take the rest of the path (`{url_path}`): their `/` is kept, each segment is still percent-encoded. |
| `pathSerialization` | `[]` | Path names → `csv`, `ssv`, `tsv`, `pipes`, `object`, `object-explode`, and `label*`/`matrix*` styles. |
| `headerSerialization` | `[]` | (For plain arrays; a `Headers` class declares its own `SERIALIZATION`.) Header names → `csv`, `ssv`, `tsv`, `pipes`, `object`, `object-explode`. |
| `parameterContent` | `[]` | Parameters carried as JSON or text media (by location). |

The runtime applies `requestBody['rules']` to present native values before dispatch. Use them for rules owned by the operation, such as `uniqueItems` on its root list. An already-built DTO is serialized with its request fields. [Validation](validation.md)

### Response

| Key | Default | Meaning |
| --- | --- | --- |
| `success` | `[200]` | Statuses that are not errors. Entries may be `204`, `'2XX'` or `'default'`. |
| `responseType` | `null` | Class or scalar the success body becomes. `null` = no body. A PSR-7 `ResponseInterface` class name hands the raw response over. |
| `schemaNullable` | `false` | The JSON body may be `null`. |
| `noContentAllowed` | `false` | An empty body returns `null`. |
| `responseValidation` | `[]` | Legacy metadata. Response body rule checks are explicit methods on the returned model or collection where available. |
| `responseMediaType` | `application/json` | Sent in `Accept`. |
| `responseEncoding` | `json` | `json`, `text`, `binary`, or a streaming one: `jsonl`, `json-seq`, `sse` (the call then returns a `\Generator`). |
| `responseTypes` | `[]` | Per-status entries (below). Overrides the single-response keys above. |
| `errorResponses` | `[]` | Status (or `default`, `'4XX'`) → error entry, same shape as `responseTypes`. A DTO payload is also `ApiException::$error`. |
| `responseHeaders` | `[]` | Status (or `default`) → header name → `['type' => 'string'\|'integer'\|'number'\|'boolean'\|'array', 'items' =>, 'required' =>, 'rules' =>]`. |

A **response entry** (`responseTypes[200]`, `errorResponses[404]`) is:

```php
['type' => User::class, 'schemaNullable' => false,
 'rules' => [], 'mediaType' => 'application/json', 'encoding' => 'json']
```

To offer several decodable representations for one status, give the entry `alternatives`:

```php
200 => ['type' => null, 'schemaNullable' => false, 'alternatives' => [
    ['type' => Report::class, 'schemaNullable' => false, 'mediaType' => 'application/json', 'encoding' => 'json'],
    ['type' => 'string',      'schemaNullable' => false, 'mediaType' => 'text/csv',         'encoding' => 'text'],
    ['type' => '\\Psr\\Http\\Message\\ResponseInterface', 'schemaNullable' => false, 'mediaType' => 'image/*', 'encoding' => 'binary'],
]]
```

The response `Content-Type` picks the alternative, most specific first (`application/vnd.api+json`, then `application/*+json`, `text/*`, `*/*`).

### Servers

| Key | Default | Meaning |
| --- | --- | --- |
| `serverUrl` | `null` | A fixed server for this operation. Absolute, or relative to the base URL. |
| `servers` | `[]` | Selectable servers: `['url' => 'https://{region}.api.test', 'name' => 'prod', 'variables' => ['region' => ['default' => 'eu', 'enum' => ['eu','us']]]]`. The first is the default. Mutually exclusive with `serverUrl`. |

A client class may also declare `protected const SERVERS = [...]` (same shape) so `Client::serverUrl()` can build the base URL, and `SECURITY_SCHEMES` (below).

### Security schemes

Declared once on the client:

```php
protected const array SECURITY_SCHEMES = [
    'ApiKeyAuth' => ['type' => 'apiKey', 'scheme' => null,     'location' => 'header', 'parameterName' => 'X-Api-Key'],
    'BearerAuth' => ['type' => 'http',   'scheme' => 'bearer', 'location' => null,     'parameterName' => null],
    'BasicAuth'  => ['type' => 'http',   'scheme' => 'basic',  'location' => null,     'parameterName' => null],
    'OAuth'      => ['type' => 'oauth2', 'scheme' => null,     'location' => null,     'parameterName' => null],
];
```

`apiKey` supports `header`, `query` and `cookie`. The runtime sends `oauth2` and `openIdConnect` schemes as bearer tokens (sdk-generator 1.3.0 and later emit them; an `openIdConnect` scheme also carries its `openIdConnectUrl`, and `mutualTLS` is emitted from 1.9.0) (see [Authentication](authentication.md)). A requirement lists the scopes needed together. Use separate security requirements for alternatives. The runtime expands placeholders such as `view_categories:{projectKey}` using the current path values before comparing them to the token's granted scopes.

## Models

Generated models extend `DTO` and declare:

| Constant | Meaning |
| --- | --- |
| `REQUIRED_FIELDS` | Field names that must be present. Optional: `DTO` declares it empty, so a model with no required fields leaves it out. |
| `VALIDATION` | Field → rules. |
| `MODEL_VALIDATION` | Rules for the model as a whole. |

Parameter objects extend `Model` through `Param`, one class per location: `PathParams`, `QueryParams`, `Headers` and `CookieParams`. Their properties are the parameters; a name PHP cannot spell carries `#[Wire('X-Trace')]`. `QueryParams` and `Headers` declare `SERIALIZATION` (name → wire format) and `CONTENT` (parameters sent as JSON or text media), `QueryParams` also `ALLOW_RESERVED`, and `CookieParams` `CONTENT`.

Collections extend the typed-array library's `\TypedArray\TypedArray` (`$expected_type`, `$item_rules`, `$array_rules`; see [its rules](https://github.com/sdk-generator/typed-array/blob/master/docs/rules.md)), maps extend `Map` (`VALUE_TYPE`, `VALUE_NULLABLE`, `VALUE_VALIDATION`, `MAP_VALIDATION`), and `oneOf`/`anyOf` wrappers extend `OneOf`/`AnyOf` (`TYPES`, `SELECTOR`, `FALLBACK`, `DISCRIMINATOR_PROPERTY`, `DISCRIMINATOR_MAPPING`, and with whole-schema checks `BRANCH_SCHEMAS`, `SCHEMA_DEFINITIONS`).

## Stability

The metadata format is a contract between a generator and a runtime of the **same major version**. It is not for application code. See [Public API and versioning](PUBLIC_API.md).
