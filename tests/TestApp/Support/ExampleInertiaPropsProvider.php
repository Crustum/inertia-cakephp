<?php
declare(strict_types=1);

namespace TestApp\Support;

use Crustum\InertiaCakephp\Prop\ProvidesInertiaProperties;
use Crustum\InertiaCakephp\Prop\RenderContext;

/**
 * Example inertia props provider stub.
 */
class ExampleInertiaPropsProvider implements ProvidesInertiaProperties
{
    /**
     * Create a new provider instance.
     *
     * @param array<string, mixed> $props Props to provide
     */
    public function __construct(protected array $props = [])
    {
    }

    /**
     * Get the properties to be provided to Inertia.
     *
     * @param \Crustum\InertiaCakephp\Prop\RenderContext $context Render context
     * @return iterable<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): iterable
    {
        return $this->props;
    }
}
