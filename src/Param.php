<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime;

/** Fields of one operation location. Uninitialized properties remain absent. */
abstract class Param extends Model
{
    /** @return array<string, bool|float|int|string|list<bool|float|int|string>|Model|Map|TypedArray|null> Initialized values under their OpenAPI wire names. */
    public function toArray(): array
    {
        $fields = \SDKGenerator\Runtime\Execution\InputBuilder::operationFields($this);
        return array_merge($fields['path'], $fields['query'], $fields['header'], $fields['cookie']);
    }
}
