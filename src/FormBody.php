<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime;

/** A form body. Its operation supplies the encoding and serialization rules. */
abstract class FormBody extends Model implements \Stringable
{
    /** @var array<string,'multi'|'csv'|'ssv'|'tsv'|'pipes'|'form-object'|'form-object-explode'|'deepObject'|'nested'> */
    protected const array SERIALIZATION = [];

    public function __toString(): string
    {
        return FormSerializer::encode($this, static::SERIALIZATION);
    }

    /** @param mixed ...$fields Named fields, or one decoded object for hydration. */
    public function __construct(mixed ...$fields)
    {
        if (array_is_list($fields) && count($fields) === 1 && is_object($fields[0])) {
            $fields = get_object_vars($fields[0]);
        }
        foreach ($fields as $name => $value) {
            if (!is_string($name)) {
                throw new \InvalidArgumentException('Form bodies accept named fields or one decoded object.');
            }
            $this->assignMember($name, $value);
        }
        $this->validateLevel('request');
    }
}
