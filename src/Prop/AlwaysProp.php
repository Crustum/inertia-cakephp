<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

/**
 * Always prop.
 *
 * Always included in responses, bypassing partial reload filtering.
 */
class AlwaysProp implements SupportsLiveUpdates
{
    use HasLiveUpdatesTrait;
    use ResolvesCallablesTrait;

    /**
     * The property value.
     *
     * @var mixed
     */
    protected mixed $value;

    /**
     * Create a new always property instance.
     *
     * @param mixed $value Property value
     */
    public function __construct(mixed $value)
    {
        $this->value = $value;
    }

    /**
     * Resolve the property value.
     *
     * @return mixed
     */
    public function __invoke(): mixed
    {
        return $this->resolveCallable($this->value);
    }
}
