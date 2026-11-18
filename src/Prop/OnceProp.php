<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

/**
 * Once prop.
 *
 * Resolved only once, the client tracks loaded keys.
 */
class OnceProp implements Onceable, SupportsLiveUpdates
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
     * Create a new once property instance.
     *
     * @param callable $callback Resolver callback
     */
    public function __construct(callable $callback)
    {
        $this->callback = $callback;
        $this->once = true;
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
