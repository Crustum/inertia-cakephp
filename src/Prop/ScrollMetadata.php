<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

use Cake\Datasource\Paging\PaginatedInterface;
use InvalidArgumentException;

/**
 * Scroll metadata.
 */
class ScrollMetadata implements ProvidesScrollMetadata
{
    /**
     * Create a new scroll metadata instance.
     *
     * @param string $pageName Page name parameter
     * @param string|int|null $previousPage Previous page identifier
     * @param string|int|null $nextPage Next page identifier
     * @param string|int|null $currentPage Current page identifier
     */
    public function __construct(
        protected string $pageName,
        protected int|string|null $previousPage = null,
        protected int|string|null $nextPage = null,
        protected int|string|null $currentPage = null,
    ) {
    }

    /**
     * Create a scroll metadata instance from a CakePHP paginator.
     *
     * @param mixed $value Paginator value
     * @return self
     */
    public static function fromPaginated(mixed $value): self
    {
        if (!$value instanceof PaginatedInterface) {
            throw new InvalidArgumentException('The given value is not a CakePHP paginator instance. Use a custom callback to extract pagination metadata.');
        }

        return new self(
            'page',
            $value->hasPrevPage() ? $value->currentPage() - 1 : null,
            $value->hasNextPage() ? $value->currentPage() + 1 : null,
            $value->currentPage(),
        );
    }

    /**
     * Get the page name parameter.
     *
     * @return string
     */
    public function getPageName(): string
    {
        return $this->pageName;
    }

    /**
     * Get the previous page identifier.
     *
     * @return string|int|null
     */
    public function getPreviousPage(): int|string|null
    {
        return $this->previousPage;
    }

    /**
     * Get the next page identifier.
     *
     * @return string|int|null
     */
    public function getNextPage(): int|string|null
    {
        return $this->nextPage;
    }

    /**
     * Get the current page identifier.
     *
     * @return string|int|null
     */
    public function getCurrentPage(): int|string|null
    {
        return $this->currentPage;
    }

    /**
     * Convert the scroll metadata instance to an array.
     *
     * @return array{pageName: string, previousPage: int|string|null, nextPage: int|string|null, currentPage: int|string|null}
     */
    public function toArray(): array
    {
        return [
            'pageName' => $this->getPageName(),
            'previousPage' => $this->getPreviousPage(),
            'nextPage' => $this->getNextPage(),
            'currentPage' => $this->getCurrentPage(),
        ];
    }
}
