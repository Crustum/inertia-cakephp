<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\DevTool;

use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\Support\ContainerRegistry;

/**
 * DevTool entry point.
 *
 * Reports whether recording is enabled and resolves the request recorder.
 */
class DevTool
{
    /**
     * Route default key holding the render source.
     *
     * @var string
     */
    public const RENDER_SOURCE_KEY = '__inertiaDevtoolsRenderSource';

    /**
     * Shared recorder instance.
     *
     * @var \Crustum\InertiaCakephp\DevTool\RequestRecorder|null
     */
    protected static ?RequestRecorder $recorder = null;

    /**
     * Determine if devtools recording is enabled.
     *
     * @return bool
     */
    public static function enabled(): bool
    {
        $configured = Configure::read('InertiaCakephp.devtools.enabled');

        if ($configured === null) {
            return (bool)Configure::read('debug', false);
        }

        return (bool)$configured;
    }

    /**
     * Set the shared recorder instance.
     *
     * @param \Crustum\InertiaCakephp\DevTool\RequestRecorder|null $recorder Recorder
     * @return void
     */
    public static function setRecorder(?RequestRecorder $recorder): void
    {
        static::$recorder = $recorder;
    }

    /**
     * The recorder to report the request lifecycle to, or null when nothing should be recorded.
     *
     * @param \Cake\Http\ServerRequest|null $request Current request
     * @return \Crustum\InertiaCakephp\DevTool\RequestRecorder|null
     */
    public static function recorder(?ServerRequest $request = null): ?RequestRecorder
    {
        if (!static::enabledForRequest($request)) {
            return null;
        }

        if (static::$recorder instanceof RequestRecorder) {
            return static::$recorder;
        }

        $container = ContainerRegistry::getInstance();

        if ($container->has(RequestRecorder::class)) {
            $recorder = $container->get(RequestRecorder::class);
            assert($recorder instanceof RequestRecorder);

            return static::$recorder = $recorder;
        }

        return static::$recorder = new RequestRecorder();
    }

    /**
     * Whether the given request should be recorded.
     *
     * @param \Cake\Http\ServerRequest|null $request Current request
     * @return bool
     */
    public static function enabledForRequest(?ServerRequest $request = null): bool
    {
        if (!static::enabled()) {
            return false;
        }

        $patterns = array_values(array_filter(
            (array)Configure::read('InertiaCakephp.devtools.except', []),
            is_string(...),
        ));

        if ($patterns === [] || !$request instanceof ServerRequest) {
            return true;
        }

        $path = ltrim($request->getPath(), '/');

        foreach ($patterns as $pattern) {
            if (fnmatch($pattern, $path)) {
                return false;
            }
        }

        return true;
    }
}
