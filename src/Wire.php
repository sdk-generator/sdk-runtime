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
     * The PHP property a wire name is read into.
     *
     * @internal Used by the runtime itself; not covered by the backward-compatibility promise.
     * @param class-string $class
     */
    public static function property(string $class, string $wireName): string
    {
        if (!isset(self::$propertyNames[$class])) {
            self::names($class);
        }
        return self::$propertyNames[$class][$wireName] ?? $wireName;
    }
}
