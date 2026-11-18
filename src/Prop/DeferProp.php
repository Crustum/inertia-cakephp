<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

/**
 * Deferred prop.
 *
 * Excluded from the initial page load, evaluated when requested by the frontend.
 */
class DeferProp implements Deferrable, IgnoreFirstLoad, Mergeable, Onceable, Rescuable, SupportsLiveUpdates
{
    use DefersPropsTrait;
    use HasLiveUpdatesTrait;
    use MergesPropsTrait;
    use ResolvesCallablesTrait;
    use ResolvesOnceTrait;

    /**
     * The callback to resolve the property.
     *
     * @var callable
     */
    protected $callback;

    /**
     * Indicates if exceptions should be rescued during deferred resolution.
     *
     * @var bool
     */
    protected bool $rescue;

    /**
     * Create a new deferred property instance.
     *
     * @param callable $callback Resolver callback
     * @param string|null $group Defer group
     * @param bool $rescue Rescue resolution errors
     */
    public function __construct(callable $callback, ?string $group = null, bool $rescue = false)
    {
        $this->callback = $callback;
        $this->rescue = $rescue;
        $this->defer($group);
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

    /**
     * Determine if deferred resolution errors should be rescued.
     *
     * @return bool
     */
    public function shouldRescue(): bool
    {
        return $this->rescue;
    }
}
