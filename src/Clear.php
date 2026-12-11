<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime;

/**
 * The empty string an API takes to clear a field (`"description": ""`, `metadata=` in a form).
 *
 * Some APIs declare a field as one value or an empty string: `anyOf: [{type: string, maxLength: 150}, {type: string,
 * enum: [""]}]`. The empty string there is not a value of the field but an order to empty it, so the generated property is
 * `string|Clear` (or `AddressDTO|Clear`, ...): assign `Clear::Value` to send `""`, and read `Clear::Value` when the API answers
 * `""`. The field's own rules (its `maxLength`, its object shape) are never checked against it.
 */
enum Clear: string
{
    case Value = '';
}
