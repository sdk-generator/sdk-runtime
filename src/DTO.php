<?php
declare(strict_types=1);

namespace SDKGenerator\Runtime;

/** A JSON model with shared field validation and hydration. */
class DTO extends Model implements \JsonSerializable, \Stringable
{
    public function __construct(?object $json = null)
    {
        if ($json === null) {
            return;
        }

        $reading = self::isReadingResponse();
        if (!$reading && array_key_exists('jsonSchema', static::MODEL_VALIDATION)) {
            Constraints::validate(SchemaValidator::snapshot($json), ['jsonSchema' => static::MODEL_VALIDATION['jsonSchema']], static::class);
        }
        foreach (get_object_vars($json) as $key => $value) {
            $this->assignMember((string) $key, $value);
        }

        // Built by you, the model checks itself, one level: what it requires, its own rules and the rules of the model as
        // a whole (what is inside it was checked as it was built, so nothing is walked twice). Built from an API's
        // answer it checks nothing: the answer is the truth, and only PHP's own type errors can refuse it.
        if (!$reading) {
            $this->validateLevel('neutral');
        }
    }

    /** Construct through the shared hydrator so a base model can dispatch to a subtype. */
    public static function fromValue(object $json): static
    {
        $result = Hydrator::hydrate($json, static::class, false, static::class);
        if (!$result instanceof static) {
            throw new \LogicException('Hydrator returned an incompatible DTO.');
        }
        return $result;
    }

    public function jsonSerialize(): object
    {
        return $this->serializeValidated('neutral');
    }

    public function __toString(): string
    {
        return json_encode($this, JSON_THROW_ON_ERROR);
    }
}
