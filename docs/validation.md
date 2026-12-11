# Validation

Model rules run when you assign fields or construct a populated model. Use explicit validation when you need to check the whole model. Native request bodies can also carry rules specific to the operation.

| When | What is checked | Failure |
| --- | --- | --- |
| You assign a property (`$user->age = 5`) | The rules of that property, once, through a PHP 8.4 `set` hook that the generator writes on every property that has rules | `UnexpectedValueException`; the value is not stored |
| You build a DTO from decoded JSON (`new User($json)`) | The declared properties, required fields and model-level rules | `UnexpectedValueException`, `TypeError` or `ValueError` |
| A collection or map changes (`append`, `$list[] = $value`, `$map['key'] = $value`) | Item rules and container rules | `TypeError` or `\TypedArray\RuleViolation` for a typed list. `UnexpectedValueException` for a broken map rule |
| You call `$model->validate()` or `$dto->validateForResponse()` | Required fields, rules, and nested models, maps and collections | `UnexpectedValueException` or `\TypedArray\RuleViolation` for a rule violation |
| You call `$list->validateContents()` | The typed list's item types, item rules and list rules | `TypeError` or `\TypedArray\RuleViolation` |
| A request is sent | Operation rules on native bodies and values needed for serialization, such as a path parameter | `InvalidArgumentException` or `UnexpectedValueException` before dispatch |
| A response body is read | JSON syntax where applicable, the declared PHP types and enum cases. Schema rules and required fields are checked on demand | `InvalidResponseException` with the raw response and the original cause |

`json_encode($model)` and `(string) $model` only serialize.

What a hook cannot see or allow: a list stored in a plain array property that is changed in place (`$model->ids[] = 1`) is not checked, because the generator puts no hook on array properties (PHP raises an Error when a hooked property is edited in place); use a typed collection for lists with rules (its `append` and `offsetSet` check), or assign the whole list. A property that has a hook cannot be unset: `unset($model->name)` is an Error in PHP 8.4, so assign a value instead. Call `validate()` when you want everything looked at.

Message format: `Validation <rule> failed at <where> (<limit>).` For example `Validation maxLength failed at Acme\Accounts\DTOs\NewUser::name (limit 50).`

## Rules

Rules come from the API's schema. You do not write them; this is what they mean.

| Rule | Applies to | Meaning |
| --- | --- | --- |
| `type`, `nullable`, required fields | all | Scalar type, whether `null` is allowed, which fields must be present |
| `enum`, `const` | all | One of the listed values / exactly this value |
| `minLength`, `maxLength` | strings | Length in Unicode characters (not bytes) |
| `pattern` | strings | Regular expression (PCRE; see [Differences](#differences-from-the-schema-language)) |
| `format` | strings, integers | See [Formats](#formats) |
| `minimum`, `maximum`, `exclusiveMinimum`, `exclusiveMaximum`, `multipleOf` | numbers | Range and step |
| `minItems`, `maxItems`, `uniqueItems` | lists | Count, and no duplicates |
| `minProperties`, `maxProperties` | objects, maps | Number of fields |
| composition and conditions (`allOf`, `anyOf`, `oneOf`, `not`, `if`/`then`/`else`, `contains`, dependent rules, tuple prefixes, `propertyNames`…) | all | Evaluated from the original schema by an embedded JSON Schema validator |

When you construct an empty DTO and set fields one at a time, call `validateForRequest()` before sending if you want to check the whole request. Request validation excludes `readOnly` fields. Response validation excludes `writeOnly` fields from required-field and field-rule checks.

## Formats

`format` (`date-time`, `uuid`, `email`, `int64`…) is documentation by default, as JSON Schema and OpenAPI 3.1 specify. A generated SDK asserts formats only if its generator was asked to (`--validate-formats`). When asserted:

- an unknown format, or one that does not apply to the value's type, asserts nothing and never fails;
- `float`, `double`, `password` and `binary` are never asserted;
- validation checks the text only: `date-time` stays a `string`, it is not turned into a `DateTimeImmutable`.

Supported formats, and where they differ from the standard, are listed in [FORMATS.md](FORMATS.md).

## Differences from the schema language

- `pattern` uses PCRE with the `u` flag, not the ECMA-262 dialect JSON Schema names. Most expressions behave the same; a few (`\Z`, some Unicode escapes) do not.
- Numbers beyond the PHP integer range arrive as floats and fail integer rules; they are not silently truncated.
- There is no remote schema loading: only the rules generated into the SDK are evaluated.

## Turning validation off

The SDK applies generated input rules automatically. If a rule is wrong, fix the API specification and regenerate the SDK.
