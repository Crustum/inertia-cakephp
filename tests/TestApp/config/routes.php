<?php
declare(strict_types=1);

/**
 * Routes configuration for TestApp
 *
 * This file defines the routes used during testing.
 */

use Cake\Routing\RouteBuilder;

return static function (RouteBuilder $routes): void {
    $routes->scope('/', function (RouteBuilder $builder): void {
        $builder->connect('/example-url', ['controller' => 'InertiaPages', 'action' => 'example']);
        $builder->connect('/optional-url', ['controller' => 'InertiaPages', 'action' => 'optional']);
        $builder->connect('/deferred-url', ['controller' => 'InertiaPages', 'action' => 'deferred']);
        $builder->connect('/flash-page-url', ['controller' => 'InertiaPages', 'action' => 'flashPage']);
        $builder->connect('/redirect-flash', ['controller' => 'InertiaPages', 'action' => 'redirectFlash']);
        $builder->connect('/redirect-double', ['controller' => 'InertiaPages', 'action' => 'redirectDouble']);
        $builder->connect(
            '/redirect-intermediate',
            ['controller' => 'InertiaPages', 'action' => 'redirectIntermediate'],
        );
        $builder->connect('/dashboard', ['controller' => 'InertiaPages', 'action' => 'dashboard']);
        $builder->connect('/flash-back', ['controller' => 'InertiaPages', 'action' => 'flashBack']);
        $builder->connect('/big-int-url', ['controller' => 'InertiaPages', 'action' => 'bigInt']);
        $builder->connect('/nested-url', ['controller' => 'InertiaPages', 'action' => 'nested']);
        $builder->connect('/plain-url', ['controller' => 'InertiaPages', 'action' => 'plain']);

        $builder->fallbacks('DashedRoute');
    });
};
