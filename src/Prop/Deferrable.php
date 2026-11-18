<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

/**
 * Deferrable contract.
 */
interface Deferrable
{
    /**
     * Determine if this property should be deferred.
     *
     * @return bool
     */
    public function shouldDefer(): bool;

    /**
     * Get the defer group for this property.
     *
     * @return string
     */
    public function group(): string;
}
