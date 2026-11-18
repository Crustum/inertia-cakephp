<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

/**
 * Rescuable contract.
 */
interface Rescuable
{
    /**
     * Determine if resolution errors should be rescued.
     *
     * @return bool
     */
    public function shouldRescue(): bool;
}
