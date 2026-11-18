<?php
declare(strict_types=1);

namespace TestApp\Support;

use Crustum\InertiaCakephp\Prop\ResolvesCallablesTrait;

/**
 * Trait user for tests.
 */
class CallableUser
{
    use ResolvesCallablesTrait;

    /**
     * Resolve through the trait.
     *
     * @param mixed $value Value to resolve
     * @return mixed
     */
    public function resolve(mixed $value): mixed
    {
        return $this->resolveCallable($value);
    }
}
