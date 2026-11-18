<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Ssr;

/**
 * Has health check contract.
 */
interface HasHealthCheck
{
    /**
     * Determine if the SSR server is healthy and responsive.
     *
     * @return bool
     */
    public function isHealthy(): bool;
}
