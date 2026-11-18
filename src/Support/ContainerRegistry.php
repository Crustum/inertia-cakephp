<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Support;

use Cake\Core\Container;
use Cake\Core\ContainerInterface;

/**
 * Global container registry for Inertia.
 *
 * Provides static access to the CakePHP container for callable resolution
 * in production (set by the plugin) and tests (set manually).
 */
class ContainerRegistry
{
    /**
     * Shared container instance.
     *
     * @var \Cake\Core\ContainerInterface|null
     */
    protected static ?ContainerInterface $instance = null;

    /**
     * Get the global container instance.
     *
     * @return \Cake\Core\ContainerInterface
     */
    public static function getInstance(): ContainerInterface
    {
        return static::$instance ??= new Container();
    }

    /**
     * Set the global container instance.
     *
     * @param \Cake\Core\ContainerInterface|null $instance Container instance
     * @return void
     */
    public static function setInstance(?ContainerInterface $instance): void
    {
        static::$instance = $instance;
    }
}
