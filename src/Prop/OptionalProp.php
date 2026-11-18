<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

/**
 * Optional prop.
 *
 * Only included when explicitly requested via partial reloads.
 */
class OptionalProp implements IgnoreFirstLoad, Onceable, SupportsLiveUpdates
{
    use HasLiveUpdatesTrait;
    use ResolvesCallablesTrait;
    use ResolvesOnceTrait;

    /**
     * The callback to resolve the property.
     *
     * @var callable
     */
    protected $callback;

    /**
     * Create a new optional property instance.
     *
     * @param callable $callback Resolver callback
     */
    public function __construct(callable $callback)
    {
        $this->callback = $callback;
    }

    /**
     * Resolve the property value.
     *
     * @return mixed
     */
    public function __invoke(): mixed
    {
        return $this->resolveCallable($this->callback);
    }
}
