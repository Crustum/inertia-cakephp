<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Support;

/**
 * Deferred callbacks collector.
 *
 * CakePHP has no request lifecycle hook that survives a client-side redirect,
 * so callbacks registered during an Inertia action are stored here and run
 * when the response tells the client to perform the redirect itself.
 */
class DeferredCallbacks
{
    /**
     * Pending callbacks.
     *
     * @var array<int, array{callback: callable, always: bool}>
     */
    protected static array $callbacks = [];

    /**
     * Register a callback to run after the response is sent.
     *
     * @param callable $callback Callback
     * @return void
     */
    public static function defer(callable $callback): void
    {
        static::$callbacks[] = ['callback' => $callback, 'always' => false];
    }

    /**
     * Mark every pending callback to run even on a client redirect.
     *
     * @return void
     */
    public static function markAlways(): void
    {
        foreach (static::$callbacks as $index => $entry) {
            static::$callbacks[$index]['always'] = true;
        }
    }

    /**
     * Run the pending callbacks and flush the collector.
     *
     * @param bool $onlyAlways Run only callbacks marked as always
     * @return void
     */
    public static function run(bool $onlyAlways = false): void
    {
        $pending = static::$callbacks;
        static::$callbacks = [];

        foreach ($pending as $entry) {
            if ($onlyAlways && !$entry['always']) {
                continue;
            }

            ($entry['callback'])();
        }
    }

    /**
     * Flush the pending callbacks without running them.
     *
     * @return void
     */
    public static function flush(): void
    {
        static::$callbacks = [];
    }
}
