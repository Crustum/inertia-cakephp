<?php
declare(strict_types=1);

namespace TestApp\Support;

use Crustum\InertiaCakephp\Middleware\InertiaMiddleware;

/**
 * Middleware with a share root view stub.
 */
class DevToolsRootViewMiddleware extends InertiaMiddleware
{
    /**
     * The root template.
     *
     * @var string
     */
    protected string $rootView = 'devtools-app';
}
