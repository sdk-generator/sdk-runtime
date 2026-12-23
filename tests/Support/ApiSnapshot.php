<?php
declare(strict_types=1);

namespace SDKRuntime\Tests\Support;

use ReflectionClass;
use ReflectionClassConstant;
use ReflectionEnum;
use ReflectionParameter;
use ReflectionProperty;
use SDKRuntime\ApiClient;
use SDKRuntime\Request\{QueryParams, UriParams};

/** Record public signatures and the extension points used by SDK authors. */
final class ApiSnapshot
{
    private const array EXTENSIONS = [
        ApiClient::class => ['call', 'connector'],
        QueryParams::class => ['CSV'],
        UriParams::class => ['CSV'],
    ];

    public static function render(string $srcDir): string
    {
        $classes = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($srcDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($srcDir) + 1, -4);
            $name = 'SDKRuntime\\' . str_replace('/', '\\', $relative);
            if (!class_exists($name) && !interface_exists($name) && !trait_exists($name)) {
                throw new \LogicException("Cannot load $name from $relative.php");
            }
            $class = new ReflectionClass($name);
            if (!self::internal($class->getDocComment())) {
                $classes[$name] = self::header($class) . self::members($class);
            }
        }
        ksort($classes);
        return implode("\n\n", $classes) . "\n";
    }

    private static function internal(string|false $doc): bool
    {
        return $doc !== false && str_contains($doc, '@internal');
    }

    /** @param ReflectionClass<object> $class */
    private static function header(ReflectionClass $class): string
    {
        $kind = match (true) {
            $class->isEnum() => 'enum',
            $class->isTrait() => 'trait',
            $class->isInterface() => 'interface',
            default => ($class->isAbstract() ? 'abstract ' : '') . ($class->isFinal() ? 'final ' : '')
                . ($class->isReadOnly() ? 'readonly ' : '') . 'class',
        };
        $line = $kind . ' ' . $class->name;
        $interfaces = $class->getInterfaceNames();
        if (enum_exists($class->name)) {
            $backing = (new ReflectionEnum($class->name))->getBackingType();
            $line .= $backing ? ': ' . $backing : '';
            $interfaces = array_diff($interfaces, [\UnitEnum::class, \BackedEnum::class]);
        }
        if ($parent = $class->getParentClass()) {
            $line .= ' extends ' . $parent->name;
            $interfaces = array_diff($interfaces, $parent->getInterfaceNames());
        }
        if ($interfaces) {
            sort($interfaces);
            $line .= ($class->isInterface() ? ' extends ' : ' implements ') . implode(', ', $interfaces);
        }
        return $line;
    }

    /** @param ReflectionClass<object> $class */
    private static function members(ReflectionClass $class): string
    {
        $lines = [];
        foreach ([...$class->getReflectionConstants(), ...$class->getProperties(), ...$class->getMethods()] as $member) {
            if ($member->getDeclaringClass()->name !== $class->name || self::internal($member->getDocComment())) {
                continue;
            }
            if (!$member->isPublic() && !($member->isProtected() && in_array($member->name, self::EXTENSIONS[$class->name] ?? [], true))) {
                continue;
            }

            $visibility = $member->isPublic() ? 'public' : 'protected';
            if ($member instanceof ReflectionClassConstant) {
                $value = $member->getValue();
                if ($member->isEnumCase()) {
                    $lines[] = 'case ' . $member->name . ($value instanceof \BackedEnum ? ' = ' . var_export($value->value, true) : '');
                } else {
                    $lines[] = 'const ' . $visibility . self::type($member->getType()) . ' ' . $member->name . ' = ' . self::value($value);
                }
            } elseif ($member instanceof ReflectionProperty) {
                if ($class->isEnum()) {
                    continue;
                }
                $lines[] = 'property ' . $visibility . ($member->isStatic() ? ' static' : '')
                    . ($member->isReadOnly() ? ' readonly' : '') . self::type($member->getType()) . ' $' . $member->name;
            } elseif (!$member->isInternal()) {
                $lines[] = 'method ' . $visibility . ($member->isStatic() ? ' static' : '')
                    . ($member->isFinal() ? ' final' : '') . ($member->isAbstract() && !$class->isInterface() ? ' abstract' : '')
                    . ' ' . ($member->returnsReference() ? '&' : '') . $member->name . '('
                    . implode(', ', array_map(self::parameter(...), $member->getParameters())) . ')'
                    . ($member->hasReturnType() ? ': ' . $member->getReturnType() : '');
            }
        }
        sort($lines);
        // Earlier PHP versions keep the name "self" in reflected type declarations.
        $name = preg_quote($class->name, '/');
        return $lines ? (string) preg_replace('/(?<![\w\\\\])' . $name . '(?![\w\\\\])/', 'self', "\n    " . implode("\n    ", $lines)) : '';
    }

    private static function type(?\ReflectionType $type): string
    {
        return $type ? ' ' . $type : '';
    }

    private static function parameter(ReflectionParameter $parameter): string
    {
        $signature = ($parameter->hasType() ? $parameter->getType() . ' ' : '')
            . ($parameter->isPassedByReference() ? '&' : '') . ($parameter->isVariadic() ? '...' : '')
            . '$' . $parameter->name;
        if (!$parameter->isDefaultValueAvailable()) {
            return $signature;
        }
        $constant = $parameter->isDefaultValueConstant() ? $parameter->getDefaultValueConstantName() : null;
        $default = $constant === null ? self::value($parameter->getDefaultValue())
            : (defined($constant) ? $constant : basename(str_replace('\\', '/', $constant)));
        return $signature . ' = ' . $default;
    }

    private static function value(mixed $value): string
    {
        return $value === [] ? '[]' : (string) preg_replace('/\s+/', ' ', var_export($value, true));
    }
}
