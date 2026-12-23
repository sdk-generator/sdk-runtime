<?php
declare(strict_types=1);

namespace SDKRuntime\Attributes;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class NullableField implements Rule
{
}
