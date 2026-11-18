<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Ssr;

use Closure;

/**
 * Disables SSR contract.
 */
interface DisablesSsr
{
    /**
     * Set the condition that determines if SSR should be disabled.
     *
     * @param \Closure|bool $condition Disable condition
     * @return void
     */
    public function disable(Closure|bool $condition): void;
}
