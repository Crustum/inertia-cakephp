<?php
declare(strict_types=1);

namespace TestApp\Support;

use Crustum\InertiaCakephp\Ssr\ExcludesSsrPaths;
use Crustum\InertiaCakephp\Ssr\Gateway;
use Crustum\InertiaCakephp\Ssr\Response;

/**
 * Counting SSR gateway stub.
 */
class CountingGateway implements Gateway, ExcludesSsrPaths
{
    /**
     * Dispatch count.
     *
     * @var int
     */
    public int $times = 0;

    /**
     * Excluded paths.
     *
     * @var array<int, string>
     */
    protected array $excluded = [];

    /**
     * Dispatch the Inertia page to the SSR engine.
     *
     * @param array<string, mixed> $page Page data
     * @return \Crustum\InertiaCakephp\Ssr\Response|null
     */
    public function dispatch(array $page): ?Response
    {
        $this->times++;

        return new Response(
            "<meta charset=\"UTF-8\" />\n<title inertia>Example SSR Title</title>\n",
            '<p>This is some example SSR content</p>',
        );
    }

    /**
     * Exclude the given paths from server-side rendering.
     *
     * @param array<int, string>|string $paths Paths to exclude
     * @return void
     */
    public function except(array|string $paths): void
    {
        $this->excluded = array_merge($this->excluded, (array)$paths);
    }

    /**
     * Get the excluded paths.
     *
     * @return array<int, string>
     */
    public function getExcludedPaths(): array
    {
        return $this->excluded;
    }
}
