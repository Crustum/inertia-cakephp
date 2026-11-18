<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

/**
 * Merge prop.
 *
 * Combined with existing client-side data during partial reloads.
 */
class MergeProp implements Mergeable, Onceable
{
    use MergesPropsTrait;
    use ResolvesCallablesTrait;
    use ResolvesOnceTrait;

    /**
     * The property value.
     *
     * @var mixed
     */
    protected mixed $value;

    /**
     * Create a new merge property instance.
     *
     * @param mixed $value Property value
     */
    public function __construct(mixed $value)
    {
        $this->value = $value;
        $this->merge = true;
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
