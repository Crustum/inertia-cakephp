<?php
declare(strict_types=1);

use Cake\Routing\RouteBuilder;

/**
 * InertiaCakephp plugin routes.
 *
 * @var \Cake\Routing\RouteBuilder $routes
 */
$routes->plugin(
    'Crustum/InertiaCakephp',
    ['path' => '/inertia-cakephp'],
    function (RouteBuilder $builder): void {
        $builder->fallbacks();
    }
);
