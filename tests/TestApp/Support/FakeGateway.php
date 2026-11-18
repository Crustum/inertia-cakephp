<?php
declare(strict_types=1);

namespace TestApp\Support;

use Crustum\InertiaCakephp\Ssr\Gateway;
use Crustum\InertiaCakephp\Ssr\Response;

/**
 * Fake SSR gateway for tests.
 */
class FakeGateway implements Gateway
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
