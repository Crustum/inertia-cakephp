<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Ssr;

/**
 * Excludes SSR paths contract.
 */
interface ExcludesSsrPaths
{
    /**
     * Exclude the given paths from server-side rendering.
     *
     * @param array<int, string>|string $paths Paths to exclude
     * @return void
     */
    public function except(array|string $paths): void;
}
