<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

/**
 * Provides inertia properties contract.
 */
interface ProvidesInertiaProperties
{
    /**
     * Get the properties to be provided to Inertia.
     *
     * @param \Crustum\InertiaCakephp\Prop\RenderContext $context Render context
     * @return iterable<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): iterable;
}
