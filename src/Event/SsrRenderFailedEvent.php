<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Event;

use Cake\Event\Event;
use Crustum\InertiaCakephp\Ssr\SsrRenderFailed;

/**
 * SSR render failed event.
 *
 * Fired when the SSR gateway fails and falls back to client-side rendering.
 * Listen on {@see self::NAME} and read the failure via {@see getFailure()}.
 *
 * @extends \Cake\Event\Event<\Crustum\InertiaCakephp\Ssr\SsrRenderFailed>
 */
class SsrRenderFailedEvent extends Event
{
    /**
     * Cake event name.
     *
     * @var string
     */
    public const NAME = 'Inertia.ssrRenderFailed';

    /**
     * Create a new event instance.
     *
     * @param \Crustum\InertiaCakephp\Ssr\SsrRenderFailed $failure Render failure details
     */
    public function __construct(SsrRenderFailed $failure)
    {
        parent::__construct(static::NAME, $failure);
    }

    /**
     * Get the render failure details.
     *
     * @return \Crustum\InertiaCakephp\Ssr\SsrRenderFailed
     */
    public function getFailure(): SsrRenderFailed
    {
        /** @var \Crustum\InertiaCakephp\Ssr\SsrRenderFailed */
        return $this->getSubject();
    }
}
