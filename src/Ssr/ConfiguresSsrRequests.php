<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Ssr;

use Closure;

/**
 * Configures SSR requests contract.
 */
interface ConfiguresSsrRequests
{
    /**
     * Configure the HTTP request that is sent to the SSR server.
     *
     * @param \Closure|null $callback Request configurator
     * @return void
     */
    public function configureRequestUsing(?Closure $callback = null): void;
}
