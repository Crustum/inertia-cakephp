<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Ssr;

/**
 * Null SSR gateway.
 *
 * Disables server-side rendering by always falling back to client-side rendering.
 */
class NullGateway implements Gateway
{
    /**
     * Dispatch the Inertia page to the SSR engine.
     *
     * @param array<string, mixed> $page Page data
     * @return \Crustum\InertiaCakephp\Ssr\Response|null
     */
    public function dispatch(array $page): ?Response
    {
        return null;
    }
}
