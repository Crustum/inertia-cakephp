<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

/**
 * Provides inertia property contract.
 */
interface ProvidesInertiaProperty
{
    /**
     * Convert the instance to an Inertia property value.
     *
     * @param \Crustum\InertiaCakephp\Prop\PropertyContext $prop Property context
     * @return mixed
     */
    public function toInertiaProperty(PropertyContext $prop): mixed;
}
