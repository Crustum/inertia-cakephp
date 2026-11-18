<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Ssr;

/**
 * SSR gateway contract.
 */
interface Gateway
{
    /**
     * Dispatch the Inertia page to the SSR engine.
     *
     * @param array<string, mixed> $page Page data
     * @return \Crustum\InertiaCakephp\Ssr\Response|null
     */
    public function dispatch(array $page): ?Response;
}
