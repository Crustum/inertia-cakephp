<?php
declare(strict_types=1);

namespace TestApp\Support;

use ArrayIterator;
use Cake\Datasource\Paging\PaginatedInterface;
use Countable;
use IteratorAggregate;
use Traversable;

/**
 * Stub paginator for tests.
 */
class StubPaginator implements Countable, IteratorAggregate, PaginatedInterface
{
    /**
     * Create a new stub paginator.
     *
     * @param int $current Current page
     * @param bool $prev Has previous page
     * @param bool $next Has next page
     */
    public function __construct(
        protected int $current = 1,
        protected bool $prev = false,
        protected bool $next = false,
    ) {
    }

    /**
     * Get the current page number.
     *
     * @return int
     */
    public function currentPage(): int
    {
        return $this->current;
    }

    /**
     * Get the number of items per page.
     *
     * @return int
     */
    public function perPage(): int
    {
        return 15;
    }

    /**
     * Get the total number of items.
     *
     * @return int|null
     */
    public function totalCount(): ?int
    {
        return null;
    }

    /**
     * Get the total number of pages.
     *
     * @return int|null
     */
    public function pageCount(): ?int
    {
        return null;
    }

    /**
     * Check if there is a previous page.
     *
     * @return bool
     */
    public function hasPrevPage(): bool
    {
        return $this->prev;
    }

    /**
     * Check if there is a next page.
     *
     * @return bool
     */
    public function hasNextPage(): bool
    {
        return $this->next;
    }

    /**
     * Get the paginated items.
     *
     * @return iterable<array-key, mixed>
     */
    public function items(): iterable
    {
        return [];
    }

    /**
     * Get an iterator for the items.
     *
     * @return \Traversable<array-key, mixed>
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator([]);
    }

    /**
     * Count the paginated items.
     *
     * @return int
     */
    public function count(): int
    {
        return 0;
    }

    /**
     * Get a paging parameter.
     *
     * @param string $name Parameter name
     * @return mixed
     */
    public function pagingParam(string $name): mixed
    {
        return null;
    }

    /**
     * Get all paging parameters.
     *
     * @return array<string, mixed>
     */
    public function pagingParams(): array
    {
        return [];
    }
}
