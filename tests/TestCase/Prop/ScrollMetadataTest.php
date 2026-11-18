<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Prop;

use Cake\TestSuite\TestCase;
use Crustum\InertiaCakephp\Prop\ScrollMetadata;
use InvalidArgumentException;
use TestApp\Support\StubPaginator;

/**
 * ScrollMetadata test.
 *
 * Cursor paginators have no CakePHP equivalent — not applicable (see history).
 */
class ScrollMetadataTest extends TestCase
{
    /**
     * Metadata is extracted from a paginator on the first page.
     *
     * @return void
     */
    public function testExtractMetadataFromPaginatorFirstPage(): void
    {
        $this->assertEquals([
            'pageName' => 'page',
            'previousPage' => null,
            'nextPage' => 2,
            'currentPage' => 1,
        ], ScrollMetadata::fromPaginated(new StubPaginator(1, false, true))->toArray());
    }

    /**
     * Metadata is extracted from a paginator on a middle page.
     *
     * @return void
     */
    public function testExtractMetadataFromPaginatorMiddlePage(): void
    {
        $this->assertEquals([
            'pageName' => 'page',
            'previousPage' => 1,
            'nextPage' => 3,
            'currentPage' => 2,
        ], ScrollMetadata::fromPaginated(new StubPaginator(2, true, true))->toArray());
    }

    /**
     * Metadata is extracted from a paginator on the last page.
     *
     * @return void
     */
    public function testExtractMetadataFromPaginatorLastPage(): void
    {
        $this->assertEquals([
            'pageName' => 'page',
            'previousPage' => 2,
            'nextPage' => null,
            'currentPage' => 3,
        ], ScrollMetadata::fromPaginated(new StubPaginator(3, true, false))->toArray());
    }

    /**
     * Non-paginators are rejected.
     *
     * @return void
     */
    public function testThrowsExceptionIfNotAPaginator(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The given value is not a CakePHP paginator instance. Use a custom callback to extract pagination metadata.');

        ScrollMetadata::fromPaginated([]);
    }
}
