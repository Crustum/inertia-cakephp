<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Prop;

use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\Page\Page;
use Crustum\InertiaCakephp\Prop\ProvidesScrollMetadata;
use Crustum\InertiaCakephp\Prop\ScrollProp;
use Crustum\InertiaCakephp\Support\Header;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use TestApp\Support\StubPaginator;

/**
 * ScrollProp unit test (response-integrated cases travel with P3).
 */
class ScrollPropTest extends InertiaTestCase
{
    /**
     * Metadata is resolved from the paginator.
     *
     * @return void
     */
    public function testResolvesMetaData(): void
    {
        $scrollProp = new ScrollProp(new StubPaginator(1, false, true));

        $metadata = $scrollProp->metadata();

        $this->assertEquals([
            'pageName' => 'page',
            'previousPage' => null,
            'nextPage' => 2,
            'currentPage' => 1,
        ], $metadata);
    }

    /**
     * Custom metadata provider wins.
     *
     * @return void
     */
    public function testResolvesCustomMetaData(): void
    {
        $customMetaCallback = fn(): ProvidesScrollMetadata => new class implements ProvidesScrollMetadata {
            /**
             * Get the page name parameter.
             *
             * @return string
             */
            public function getPageName(): string
            {
                return 'usersPage';
            }

            /**
             * Get the previous page identifier.
             *
             * @return int
             */
            public function getPreviousPage(): int
            {
                return 10;
            }

            /**
             * Get the next page identifier.
             *
             * @return int
             */
            public function getNextPage(): int
            {
                return 12;
            }

            /**
             * Get the current page identifier.
             *
             * @return int
             */
            public function getCurrentPage(): int
            {
                return 11;
            }
        };

        $scrollProp = new ScrollProp(new StubPaginator(), 'data', $customMetaCallback);

        $metadata = $scrollProp->metadata();

        $this->assertEquals([
            'pageName' => 'usersPage',
            'previousPage' => 10,
            'nextPage' => 12,
            'currentPage' => 11,
        ], $metadata);
    }

    /**
     * Merge intent follows the header.
     *
     * @return void
     */
    public function testCanSetTheMergeIntentBasedOnTheMergeIntentHeader(): void
    {
        $appendProp = new ScrollProp(new StubPaginator());
        $appendProp->configureMergeIntent();
        $this->assertContains('data', $appendProp->appendsAtPaths());
        $this->assertEmpty($appendProp->prependsAtPaths());

        $request = (new ServerRequest())->withHeader(Header::INFINITE_SCROLL_MERGE_INTENT, 'append');
        $appendProp = new ScrollProp(new StubPaginator());
        $appendProp->configureMergeIntent($request);
        $this->assertContains('data', $appendProp->appendsAtPaths());
        $this->assertEmpty($appendProp->prependsAtPaths());

        $request = (new ServerRequest())->withHeader(Header::INFINITE_SCROLL_MERGE_INTENT, 'prepend');
        $prependProp = new ScrollProp(new StubPaginator());
        $prependProp->configureMergeIntent($request);
        $this->assertContains('data', $prependProp->prependsAtPaths());
        $this->assertEmpty($prependProp->appendsAtPaths());

        $prependProp = new ScrollProp(new StubPaginator(), 'items');
        $prependProp->configureMergeIntent($request);
        $this->assertContains('items', $prependProp->prependsAtPaths());
        $this->assertEmpty($prependProp->appendsAtPaths());
    }

    /**
     * Callable metadata provider wins.
     *
     * @return void
     */
    public function testResolvesMetaDataWithCallableProvider(): void
    {
        $callableMetadata = (fn(): ProvidesScrollMetadata => new class implements ProvidesScrollMetadata {
            /**
             * Get the page name parameter.
             *
             * @return string
             */
            public function getPageName(): string
            {
                return 'callablePage';
            }

            /**
             * Get the previous page identifier.
             *
             * @return int
             */
            public function getPreviousPage(): int
            {
                return 5;
            }

            /**
             * Get the next page identifier.
             *
             * @return int
             */
            public function getNextPage(): int
            {
                return 7;
            }

            /**
             * Get the current page identifier.
             *
             * @return int
             */
            public function getCurrentPage(): int
            {
                return 6;
            }
        });

        $scrollProp = new ScrollProp([], 'data', $callableMetadata);

        $metadata = $scrollProp->metadata();

        $this->assertEquals([
            'pageName' => 'callablePage',
            'previousPage' => 5,
            'nextPage' => 7,
            'currentPage' => 6,
        ], $metadata);
    }

    /**
     * Scroll prop value is resolved only once.
     *
     * @return void
     */
    public function testScrollPropValueIsResolvedOnlyOnce(): void
    {
        $callCount = 0;

        $scrollProp = new ScrollProp(function () use (&$callCount): array {
            $callCount++;

            return ['item1', 'item2', 'item3'];
        });

        $value1 = $scrollProp();
        $value2 = $scrollProp();
        $value3 = $scrollProp();

        $this->assertEquals(1, $callCount, 'Scroll prop value callback should only be executed once');

        $this->assertEquals($value1, $value2);
        $this->assertEquals($value2, $value3);
        $this->assertEquals(['item1', 'item2', 'item3'], $value1);
    }

    /**
     * String function names are not invoked.
     *
     * @return void
     */
    public function testStringFunctionNamesAreNotInvoked(): void
    {
        $scrollProp = new ScrollProp('date');

        $this->assertSame('date', $scrollProp());
    }

    /**
     * Deferred scroll prop is excluded from initial request.
     *
     * @return void
     */
    public function testDeferredScrollPropIsExcludedFromInitialRequest(): void
    {
        $page = (new Page('Users/Index', [], [
            'users' => (new ScrollProp(fn(): StubPaginator => new StubPaginator(1, false, true)))->defer(),
        ], 'app', '123'))->toArray($this->makeRequest('/users'));

        $this->assertArrayNotHasKey('users', $page['props']);
        $this->assertSame(['default' => ['users']], $page['deferredProps']);
        $this->assertArrayNotHasKey('scrollProps', $page);
    }

    /**
     * Deferred scroll prop is resolved on partial request.
     *
     * @return void
     */
    public function testDeferredScrollPropIsResolvedOnPartialRequest(): void
    {
        $request = $this->makeRequest('/users', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Users/Index',
            'X-Inertia-Partial-Data' => 'users',
        ]);

        $page = (new Page('Users/Index', [], [
            'users' => (new ScrollProp(fn(): StubPaginator => new StubPaginator(1, false, true)))->defer(),
        ], 'app', '123'))->toArray($request);

        $this->assertInstanceOf(StubPaginator::class, $page['props']['users']);
        $this->assertArrayHasKey('scrollProps', $page);
        $this->assertSame('page', $page['scrollProps']['users']['pageName']);
        $this->assertContains('users.data', $page['mergeProps']);
    }

    /**
     * Deferred scroll prop can have custom group.
     *
     * @return void
     */
    public function testDeferredScrollPropCanHaveCustomGroup(): void
    {
        $page = (new Page('Users/Index', [], [
            'users' => (new ScrollProp(fn(): StubPaginator => new StubPaginator(1, false, true)))->defer('custom-group'),
        ], 'app', '123'))->toArray($this->makeRequest('/users'));

        $this->assertArrayNotHasKey('users', $page['props']);
        $this->assertSame(['custom-group' => ['users']], $page['deferredProps']);
    }
}
