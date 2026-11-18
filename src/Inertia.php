<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp;

use Crustum\InertiaCakephp\Page\PageFactory;
use Crustum\InertiaCakephp\Support\ContainerRegistry;
use LogicException;

/**
 * Inertia locator.
 *
 * Static access to the shared page factory. Prefer constructor injection;
 * the locator exists for prop closures and legacy call sites.
 *
 * @method static void setRootView(string $name)
 * @method static string getRootView()
 * @method static void share(string|array<array-key, mixed>|\Crustum\InertiaCakephp\Prop\ArrayableInterface|\Crustum\InertiaCakephp\Prop\ProvidesInertiaProperties $key, mixed $value = null)
 * @method static mixed getShared(string|null $key = null, mixed $default = null)
 * @method static void flushShared()
 * @method static void version(\Closure|string|null $version)
 * @method static string getVersion()
 * @method static void resolveUrlUsing(\Closure|null $urlResolver = null)
 * @method static void transformComponentUsing(\Closure|null $componentTransformer = null)
 * @method static void clearHistory()
 * @method static void preserveFragment()
 * @method static void encryptHistory(bool $encrypt = true)
 * @method static void disableSsr(\Closure|bool $condition = true)
 * @method static void withoutSsr(array<int, string>|string $paths)
 * @method static void configureSsrRequestUsing(\Closure|null $callback = null)
 * @method static \Crustum\InertiaCakephp\Prop\OptionalProp optional(callable $callback)
 * @method static \Crustum\InertiaCakephp\Prop\DeferProp defer(callable $callback, string $group = 'default', bool $rescue = false)
 * @method static \Crustum\InertiaCakephp\Prop\MergeProp merge(mixed $value)
 * @method static \Crustum\InertiaCakephp\Prop\MergeProp deepMerge(mixed $value)
 * @method static \Crustum\InertiaCakephp\Prop\AlwaysProp always(mixed $value)
 * @method static \Crustum\InertiaCakephp\Prop\ScrollProp<mixed> scroll(mixed $value, string $wrapper = 'data', \Crustum\InertiaCakephp\Prop\ProvidesScrollMetadata|callable|null $metadata = null)
 * @method static \Crustum\InertiaCakephp\Prop\LiveProp live(mixed $value, object|array<int, object|string>|string|null $on = null, \Crustum\Broadcasting\Channel\Channel|array<int, string|\Crustum\Broadcasting\Channel\Channel>|string|null $channel = null, int|null $throttle = null)
 * @method static \Crustum\InertiaCakephp\Prop\OnceProp once(callable $value)
 * @method static \Crustum\InertiaCakephp\Prop\OnceProp shareOnce(string $key, callable $callback)
 * @method static \Crustum\InertiaCakephp\Page\Page render(\BackedEnum|\UnitEnum|string $component, array<array-key, mixed>|\Crustum\InertiaCakephp\Prop\ArrayableInterface|\Crustum\InertiaCakephp\Prop\ProvidesInertiaProperties $props = [])
 * @method static array{__inertia: array{props: array<array-key, mixed>}} broadcastProps(array<array-key, mixed> $props, \Cake\Http\ServerRequest|null $request = null)
 * @method static \Cake\Http\Response location(\Cake\Http\Response|string $url, \Cake\Http\ServerRequest|null $request = null)
 * @method static void handleExceptionsUsing(callable $callback)
 * @method static static flash(\BackedEnum|\UnitEnum|array<string, mixed>|string $key, mixed $value = null, \Cake\Http\ServerRequest|null $request = null)
 * @method static \Cake\Http\Response back(\Cake\Http\ServerRequest|null $request = null, int $status = 302, string|false $fallback = false)
 * @method static array<string, mixed> getFlashed(\Cake\Http\ServerRequest|null $request = null)
 * @method static array<string, mixed> pullFlashed(\Cake\Http\ServerRequest|null $request = null)
 */
class Inertia
{
    /**
     * Shared factory instance.
     *
     * @var \Crustum\InertiaCakephp\Page\PageFactory|null
     */
    protected static ?PageFactory $instance = null;

    /**
     * Get the shared factory instance.
     *
     * @return \Crustum\InertiaCakephp\Page\PageFactory
     */
    public static function getInstance(): PageFactory
    {
        if (static::$instance instanceof PageFactory) {
            return static::$instance;
        }

        $container = ContainerRegistry::getInstance();

        if ($container->has(PageFactory::class)) {
            return static::$instance = $container->get(PageFactory::class);
        }

        return static::$instance = new PageFactory();
    }

    /**
     * Set the shared factory instance.
     *
     * @param \Crustum\InertiaCakephp\Page\PageFactory|null $factory Factory instance
     * @return void
     */
    public static function setInstance(?PageFactory $factory): void
    {
        static::$instance = $factory;
    }

    /**
     * Forward static calls to the shared factory instance.
     *
     * @param string $method Method name
     * @param array<int, mixed> $args Arguments
     * @return mixed
     */
    public static function __callStatic(string $method, array $args): mixed
    {
        $instance = static::getInstance();

        if (!method_exists($instance, $method) && !is_callable([$instance, $method])) {
            throw new LogicException("Method [{$method}] does not exist on the Inertia page factory.");
        }

        return $instance->$method(...$args);
    }
}
