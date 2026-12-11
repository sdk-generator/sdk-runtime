<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime\Tests\Support;

use SDKGenerator\Runtime\Model;

/** Test helper: the values a model holds, under the names they travel with, leaving out what was never set. */
final class Values
{
    /**
     * @param array<array-key, string> $names Wire name => property.
     * @return array<array-key, mixed>
     */
    public static function pick(Model $model, array $names): array
    {
        $values = $model->initializedProperties();
        $picked = [];
        foreach ($names as $wireName => $property) {
            if (array_key_exists($property, $values)) {
                $picked[$wireName] = $values[$property];
            }
        }
        return $picked;
    }

    /** Whether the model holds a body, and which. @return array{mixed, bool} */
    public static function body(Model $model): array
    {
        $values = $model->initializedProperties();
        return [$values['body'] ?? null, array_key_exists('body', $values)];
    }
}
