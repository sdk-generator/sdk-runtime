<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime;

/**
 * The name a property has on the wire, when it cannot be its PHP name.
 *
 * A property is called like its field in the API (`$object`, `$private`, `$empty`: PHP takes reserved words as property
 * names). Only a name that cannot be a PHP identifier (`X-Mode`, `display-name`, `@id`, `2fa`) needs this attribute:
 *
 * ```php
 * #[\SDKGenerator\Runtime\Wire('X-Mode')]
 * public ?string $XMode;
 * ```
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class Wire
{
    public function __construct(public readonly string $name) {}

    /** @var array<class-string, array<string, string>> Class => PHP property => wire name, for the properties that differ. */
    private static array $wireNames = [];
    /** @var array<class-string, array<string, string>> Class => wire name => PHP property, for the properties that differ. */
    private static array $propertyNames = [];

    /**
     * The properties of a class whose wire name is not their PHP name, read once per class.
     *
     * @internal Used by the runtime itself; not covered by the backward-compatibility promise.
     * @param class-string $class
     * @return array<string, string> PHP property => wire name.
     */
    public static function names(string $class): array
    {
        if (isset(self::$wireNames[$class])) {
            return self::$wireNames[$class];
        }
        $names = [];
        foreach ((new \ReflectionClass($class))->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            foreach ($property->getAttributes(self::class) as $attribute) {
                $names[$property->getName()] = $attribute->newInstance()->name;
            }
        }
        self::$propertyNames[$class] = array_flip($names);
        return self::$wireNames[$class] = $names;
    }

    /**
     * The declared property for a wire name. An alias is accepted under its wire spelling.
     *
     * @internal Used by the runtime itself; not covered by the backward-compatibility promise.
     */
    public static function property(object $model, string $wireName): ?string
    {
        $class = $model::class;
        if (!isset(self::$propertyNames[$class])) {
            self::names($class);
        }
        $property = self::$propertyNames[$class][$wireName] ?? $wireName;
        if (!property_exists($model, $property) || ($property === $wireName && isset(self::$wireNames[$class][$property]))) {
            return null;
        }
        return $property;
    }
}
