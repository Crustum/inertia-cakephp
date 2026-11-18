<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

/**
 * Arrayable contract.
 */
interface ArrayableInterface
{
    /**
     * Get the instance as an array.
     *
     * @return array<array-key, mixed>
     */
    public function toArray(): array;
}
