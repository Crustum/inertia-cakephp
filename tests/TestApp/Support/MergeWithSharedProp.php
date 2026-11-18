<?php
declare(strict_types=1);

namespace TestApp\Support;

use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Prop\PropertyContext;
use Crustum\InertiaCakephp\Prop\ProvidesInertiaProperty;

/**
 * Merge with shared prop stub.
 */
class MergeWithSharedProp implements ProvidesInertiaProperty
{
    /**
     * Create a new stub instance.
     *
     * @param array<int, mixed> $items Items
     */
    public function __construct(protected array $items = [])
    {
    }

    /**
     * Convert the instance to an Inertia property value.
     *
     * @param \Crustum\InertiaCakephp\Prop\PropertyContext $prop Property context
     * @return mixed
     */
    public function toInertiaProperty(PropertyContext $prop): mixed
    {
        return array_merge(Inertia::getShared($prop->key, []), $this->items);
    }
}
