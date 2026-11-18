<?php
declare(strict_types=1);

namespace TestApp\Support;

use Crustum\InertiaCakephp\Prop\ProvidesInertiaProperties;
use Crustum\InertiaCakephp\Prop\RenderContext;

/**
 * Broadcast order properties stub.
 */
class BroadcastOrderProperties implements ProvidesInertiaProperties
{
    /**
     * Get the properties to be provided to Inertia.
     *
     * @param \Crustum\InertiaCakephp\Prop\RenderContext $context Render context
     * @return iterable<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): iterable
    {
        return [
            'id' => 1,
            'status' => 'paid',
        ];
    }
}
