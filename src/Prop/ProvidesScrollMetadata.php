<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

/**
 * Provides scroll metadata contract.
 */
interface ProvidesScrollMetadata
{
    /**
     * Get the page name parameter.
     *
     * @return string
     */
    public function getPageName(): string;

    /**
     * Get the previous page identifier.
     *
     * @return string|int|null
     */
    public function getPreviousPage(): int|string|null;

    /**
     * Get the next page identifier.
     *
     * @return string|int|null
     */
    public function getNextPage(): int|string|null;

    /**
     * Get the current page identifier.
     *
     * @return string|int|null
     */
    public function getCurrentPage(): int|string|null;
}
