<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

use BackedEnum;
use JsonSerializable;
use ReflectionClass;
use SplObjectStorage;
use stdClass;
use UnitEnum;

/**
 * Preserves big integers trait.
 */
trait PreservesBigIntegersTrait
{
    /**
     * The key a big integer is transported under.
     *
     * @link https://developer.mozilla.org/en-US/docs/Web/JavaScript/Reference/Global_Objects/BigInt#use_within_json
     * @var string
     */
    protected const BIG_INTEGER_KEY = '$bigint';

    /**
     * The largest integer JavaScript represents without losing precision.
     *
     * @var int
     */
    protected const MAX_SAFE_INTEGER = 9007199254740991;

    /**
     * Indicates if integers outside JavaScript's safe range should be preserved.
     *
     * @var bool
     */
    protected bool $preserveBigIntegers = false;

    /**
     * Wrap big integers only when this response opted in.
     *
     * @param mixed $value Value to encode
     * @return mixed
     */
    protected function encodeBigIntegersWhenEnabled(mixed $value): mixed
    {
        return $this->preserveBigIntegers ? $this->encodeBigIntegers($value) : $value;
    }

    /**
     * Wrap integers outside JavaScript's safe integer range as a marker.
     *
     * @param mixed $value Value to encode
     * @param \SplObjectStorage<object, mixed>|null $seen Seen objects
     * @return mixed
     */
    protected function encodeBigIntegers(mixed $value, ?SplObjectStorage $seen = null): mixed
    {
        if (is_int($value)) {
            return $value > static::MAX_SAFE_INTEGER || $value < -static::MAX_SAFE_INTEGER
                ? [static::BIG_INTEGER_KEY => (string)$value]
                : $value;
        }

        if (is_array($value)) {
            return $this->encodeBigIntegersInArray($value, $seen);
        }

        if (!is_object($value)) {
            return $value;
        }

        $seen ??= new SplObjectStorage();

        if ($seen->offsetExists($value)) {
            return $value;
        }

        $seen->offsetSet($value);

        $encoded = $this->encodeBigIntegersInObject($value, $seen);

        $seen->offsetUnset($value);

        return $encoded;
    }

    /**
     * Wrap the big integers held by the given array.
     *
     * @param array<array-key, mixed> $value Array value
     * @param \SplObjectStorage<object, mixed>|null $seen Seen objects
     * @return array<array-key, mixed>
     */
    protected function encodeBigIntegersInArray(array $value, ?SplObjectStorage $seen): array
    {
        foreach ($value as $key => $nested) {
            $value[$key] = $this->encodeBigIntegers($nested, $seen);
        }

        return $value;
    }

    /**
     * Wrap the big integers held by the given object.
     *
     * @param object $value Object value
     * @param \SplObjectStorage<object, mixed> $seen Seen objects
     * @return mixed
     */
    protected function encodeBigIntegersInObject(object $value, SplObjectStorage $seen): mixed
    {
        if ($value instanceof BackedEnum) {
            return $this->encodeBigIntegers($value->value, $seen);
        }

        if ($value instanceof UnitEnum) {
            return $value;
        }

        if ($value instanceof JsonSerializable) {
            return $this->encodeBigIntegers($value->jsonSerialize(), $seen);
        }

        if (!$this->hasPlainJsonRepresentation($value)) {
            return $value;
        }

        return (object)$this->encodeBigIntegersInArray(get_object_vars($value), $seen);
    }

    /**
     * Determine if the object's public properties are what json_encode emits.
     *
     * @param object $value Object value
     * @return bool
     */
    protected function hasPlainJsonRepresentation(object $value): bool
    {
        if ($value instanceof stdClass) {
            return true;
        }

        foreach ([$value::class, ...class_parents($value)] as $class) {
            if ((new ReflectionClass($class))->isInternal()) {
                return false;
            }
        }

        return true;
    }
}
