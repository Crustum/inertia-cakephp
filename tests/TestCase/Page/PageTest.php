<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Page;

use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Page\Page;
use Crustum\InertiaCakephp\Prop\AlwaysProp;
use Crustum\InertiaCakephp\Prop\DeferProp;
use Crustum\InertiaCakephp\Prop\MergeProp;
use Crustum\InertiaCakephp\Prop\OptionalProp;
use Crustum\InertiaCakephp\Prop\ProvidesInertiaProperties;
use Crustum\InertiaCakephp\Prop\ProvidesScrollMetadata;
use Crustum\InertiaCakephp\Prop\RenderContext;
use Crustum\InertiaCakephp\Prop\ScrollProp;
use Crustum\InertiaCakephp\Support\Header;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use GuzzleHttp\Promise\FulfilledPromise;
use GuzzleHttp\Promise\PromiseInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use TestApp\Support\FakeResource;
use TestApp\Support\MergeWithSharedProp;

/**
 * Page test.
 *
 * Ports the JSON assertions of the upstream response suite; view-rendering
 * assertions travel with the View layer (P4).
 */
class PageTest extends InertiaTestCase
{
    /**
     * Resolve the given props to a page array.
     *
     * @param \Cake\Http\ServerRequest $request Request
     * @param array<array-key, mixed> $props Props
     * @param string $component Component name
     * @return array<string, mixed>
     */
    protected function makePage(ServerRequest $request, array $props, string $component = 'User/Edit'): array
    {
        $page = new Page($component, [], $props, 'app', '123');

        return $page->toArray($request);
    }

    /**
     * Server response.
     *
     * @return void
     */
    public function testServerResponse(): void
    {
        $request = $this->makeRequest('/user/123');

        $user = ['name' => 'Evgeny'];
        $page = $this->makePage($request, ['user' => $user]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('Evgeny', $page['props']['user']['name']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertArrayNotHasKey('clearHistory', $page);
        $this->assertArrayNotHasKey('encryptHistory', $page);
    }

    /**
     * Server response with deferred prop.
     *
     * @return void
     */
    public function testServerResponseWithDeferredProp(): void
    {
        $request = $this->makeRequest('/user/123');

        $user = ['name' => 'Evgeny'];
        $page = $this->makePage($request, [
            'user' => $user,
            'foo' => new DeferProp(fn(): string => 'bar', 'default'),
        ]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('Evgeny', $page['props']['user']['name']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame([
            'default' => ['foo'],
        ], $page['deferredProps']);
        $this->assertArrayNotHasKey('clearHistory', $page);
        $this->assertArrayNotHasKey('encryptHistory', $page);
    }

    /**
     * Server response with deferred prop and multiple groups.
     *
     * @return void
     */
    public function testServerResponseWithDeferredPropAndMultipleGroups(): void
    {
        $request = $this->makeRequest('/user/123');

        $user = ['name' => 'Evgeny'];
        $page = $this->makePage($request, [
            'user' => $user,
            'foo' => new DeferProp(fn(): string => 'foo value', 'default'),
            'bar' => new DeferProp(fn(): string => 'bar value', 'default'),
            'baz' => new DeferProp(fn(): string => 'baz value', 'custom'),
        ]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('Evgeny', $page['props']['user']['name']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame([
            'default' => ['foo', 'bar'],
            'custom' => ['baz'],
        ], $page['deferredProps']);
        $this->assertArrayNotHasKey('clearHistory', $page);
        $this->assertArrayNotHasKey('encryptHistory', $page);
    }

    /**
     * Reset users prop provider.
     *
     * @return array<string, array{0: bool}>
     */
    public static function resetUsersProp(): array
    {
        return [
            'no reset' => [false],
            'with reset' => [true],
        ];
    }

    /**
     * Server response with scroll props.
     *
     * @param bool $resetUsersProp Reset flag
     * @return void
     */
    #[DataProvider('resetUsersProp')]
    public function testServerResponseWithScrollProps(bool $resetUsersProp): void
    {
        $headers = $resetUsersProp ? [Header::RESET => 'users'] : [];
        $request = $this->makeRequest('/user/123', 'GET', $headers);

        $page = $this->makePage($request, [
            'users' => new ScrollProp(['data' => [['id' => 1]]], 'data', new class implements ProvidesScrollMetadata {
                /**
                 * Get the page name parameter.
                 *
                 * @return string
                 */
                public function getPageName(): string
                {
                    return 'page';
                }

                /**
                 * Get the previous page identifier.
                 *
                 * @return int|null
                 */
                public function getPreviousPage(): ?int
                {
                    return null;
                }

                /**
                 * Get the next page identifier.
                 *
                 * @return int
                 */
                public function getNextPage(): int
                {
                    return 2;
                }

                /**
                 * Get the current page identifier.
                 *
                 * @return int
                 */
                public function getCurrentPage(): int
                {
                    return 1;
                }
            }),
        ], 'User/Index');

        $this->assertSame('User/Index', $page['component']);
        $this->assertSame(['data' => [['id' => 1]]], $page['props']['users']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame([
            'users' => [
                'pageName' => 'page',
                'previousPage' => null,
                'nextPage' => 2,
                'currentPage' => 1,
                'reset' => $resetUsersProp,
            ],
        ], $page['scrollProps']);
    }

    /**
     * Server response with merge props.
     *
     * @return void
     */
    public function testServerResponseWithMergeProps(): void
    {
        $request = $this->makeRequest('/user/123');

        $user = ['name' => 'Evgeny'];
        $page = $this->makePage($request, [
            'user' => $user,
            'foo' => new MergeProp('foo value'),
            'bar' => new MergeProp('bar value'),
        ]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('Evgeny', $page['props']['user']['name']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame([
            'foo',
            'bar',
        ], $page['mergeProps']);
        $this->assertArrayNotHasKey('clearHistory', $page);
        $this->assertArrayNotHasKey('encryptHistory', $page);
    }

    /**
     * Server response with merge props that should prepend.
     *
     * @return void
     */
    public function testServerResponseWithMergePropsThatShouldPrepend(): void
    {
        $request = $this->makeRequest('/user/123');

        $user = ['name' => 'Evgeny'];
        $page = $this->makePage($request, [
            'user' => $user,
            'foo' => (new MergeProp('foo value'))->prepend(),
            'bar' => new MergeProp('bar value'),
        ]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('Evgeny', $page['props']['user']['name']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame(['bar'], $page['mergeProps']);
        $this->assertSame(['foo'], $page['prependProps']);
        $this->assertArrayNotHasKey('clearHistory', $page);
        $this->assertArrayNotHasKey('encryptHistory', $page);
    }

    /**
     * Server response with merge props that has nested paths to append and prepend.
     *
     * @return void
     */
    public function testServerResponseWithMergePropsThatHasNestedPathsToAppendAndPrepend(): void
    {
        $request = $this->makeRequest('/user/123');

        $user = ['name' => 'Evgeny'];
        $page = $this->makePage($request, [
            'user' => $user,
            'foo' => (new MergeProp(['data' => [['id' => 1], ['id' => 2]]]))->append('data'),
            'bar' => (new MergeProp(['data' => ['items' => [['uuid' => 1], ['uuid' => 2]]]]))->prepend('data.items'),
        ]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('Evgeny', $page['props']['user']['name']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame(['foo.data'], $page['mergeProps']);
        $this->assertSame(['bar.data.items'], $page['prependProps']);
        $this->assertArrayNotHasKey('matchPropsOn', $page);
        $this->assertArrayNotHasKey('clearHistory', $page);
        $this->assertArrayNotHasKey('encryptHistory', $page);
    }

    /**
     * Server response with merge props that has nested paths with match on strategies.
     *
     * @return void
     */
    public function testServerResponseWithMergePropsThatHasNestedPathsToAppendAndPrependWithMatchOnStrategies(): void
    {
        $request = $this->makeRequest('/user/123');

        $user = ['name' => 'Evgeny'];
        $page = $this->makePage($request, [
            'user' => $user,
            'foo' => (new MergeProp(['data' => [['id' => 1], ['id' => 2]]]))->append('data', 'id'),
            'bar' => (new MergeProp(['data' => ['items' => [['uuid' => 1], ['uuid' => 2]]]]))->prepend('data.items', 'uuid'),
        ]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('Evgeny', $page['props']['user']['name']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame(['foo.data'], $page['mergeProps']);
        $this->assertSame(['bar.data.items'], $page['prependProps']);
        $this->assertSame(['foo.data.id', 'bar.data.items.uuid'], $page['matchPropsOn']);
        $this->assertArrayNotHasKey('clearHistory', $page);
        $this->assertArrayNotHasKey('encryptHistory', $page);
    }

    /**
     * Server response with deep merge props.
     *
     * @return void
     */
    public function testServerResponseWithDeepMergeProps(): void
    {
        $request = $this->makeRequest('/user/123');

        $user = ['name' => 'Evgeny'];
        $page = $this->makePage($request, [
            'user' => $user,
            'foo' => (new MergeProp('foo value'))->deepMerge(),
            'bar' => (new MergeProp('bar value'))->deepMerge(),
        ]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('Evgeny', $page['props']['user']['name']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame([
            'foo',
            'bar',
        ], $page['deepMergeProps']);
        $this->assertArrayNotHasKey('clearHistory', $page);
        $this->assertArrayNotHasKey('encryptHistory', $page);
    }

    /**
     * Server response with match on props.
     *
     * @return void
     */
    public function testServerResponseWithMatchOnProps(): void
    {
        $request = $this->makeRequest('/user/123');

        $user = ['name' => 'Evgeny'];
        $page = $this->makePage($request, [
            'user' => $user,
            'foo' => (new MergeProp('foo value'))->matchOn('foo-key')->deepMerge(),
            'bar' => (new MergeProp('bar value'))->matchOn('bar-key')->deepMerge(),
        ]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('Evgeny', $page['props']['user']['name']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame([
            'foo',
            'bar',
        ], $page['deepMergeProps']);

        $this->assertSame([
            'foo.foo-key',
            'bar.bar-key',
        ], $page['matchPropsOn']);
        $this->assertArrayNotHasKey('clearHistory', $page);
        $this->assertArrayNotHasKey('encryptHistory', $page);
    }

    /**
     * Server response with defer and merge props.
     *
     * @return void
     */
    public function testServerResponseWithDeferAndMergeProps(): void
    {
        $request = $this->makeRequest('/user/123');

        $user = ['name' => 'Evgeny'];
        $page = $this->makePage($request, [
            'user' => $user,
            'foo' => (new DeferProp(fn(): string => 'foo value', 'default'))->merge(),
            'bar' => new MergeProp('bar value'),
        ]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('Evgeny', $page['props']['user']['name']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame([
            'default' => ['foo'],
        ], $page['deferredProps']);
        $this->assertSame([
            'foo',
            'bar',
        ], $page['mergeProps']);
        $this->assertArrayNotHasKey('clearHistory', $page);
        $this->assertArrayNotHasKey('encryptHistory', $page);
    }

    /**
     * Server response with defer and deep merge props.
     *
     * @return void
     */
    public function testServerResponseWithDeferAndDeepMergeProps(): void
    {
        $request = $this->makeRequest('/user/123');

        $user = ['name' => 'Evgeny'];
        $page = $this->makePage($request, [
            'user' => $user,
            'foo' => (new DeferProp(fn(): string => 'foo value', 'default'))->deepMerge(),
            'bar' => (new MergeProp('bar value'))->deepMerge(),
        ]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('Evgeny', $page['props']['user']['name']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame([
            'default' => ['foo'],
        ], $page['deferredProps']);
        $this->assertSame([
            'foo',
            'bar',
        ], $page['deepMergeProps']);
        $this->assertArrayNotHasKey('clearHistory', $page);
        $this->assertArrayNotHasKey('encryptHistory', $page);
    }

    /**
     * Exclude merge props from partial only response.
     *
     * @return void
     */
    public function testExcludeMergePropsFromPartialOnlyResponse(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'User/Edit',
            'X-Inertia-Partial-Data' => 'user',
        ]);

        $user = ['name' => 'Evgeny'];
        $page = $this->makePage($request, [
            'user' => $user,
            'foo' => new MergeProp('foo value'),
            'bar' => new MergeProp('bar value'),
        ]);

        $props = $page['props'];

        $this->assertSame('Evgeny', $props['user']['name']);
        $this->assertArrayNotHasKey('foo', $props);
        $this->assertArrayNotHasKey('bar', $props);
        $this->assertArrayNotHasKey('mergeProps', $page);
    }

    /**
     * Exclude merge props from partial except response.
     *
     * @return void
     */
    public function testExcludeMergePropsFromPartialExceptResponse(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'User/Edit',
            'X-Inertia-Partial-Except' => 'foo',
        ]);

        $user = ['name' => 'Evgeny'];
        $page = $this->makePage($request, [
            'user' => $user,
            'foo' => new MergeProp('foo value'),
            'bar' => new MergeProp('bar value'),
        ]);

        $props = $page['props'];

        $this->assertSame('Evgeny', $props['user']['name']);
        $this->assertArrayNotHasKey('foo', $props);
        $this->assertArrayHasKey('bar', $props);
        $this->assertSame(['bar'], $page['mergeProps']);
    }

    /**
     * Exclude merge props when passed in reset header.
     *
     * @return void
     */
    public function testExcludeMergePropsWhenPassedInResetHeader(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'User/Edit',
            'X-Inertia-Partial-Data' => 'foo',
            'X-Inertia-Reset' => 'foo',
        ]);

        $user = ['name' => 'Evgeny'];
        $page = $this->makePage($request, [
            'user' => $user,
            'foo' => new MergeProp('foo value'),
            'bar' => new MergeProp('bar value'),
        ]);

        $props = $page['props'];

        $this->assertSame('foo value', $props['foo']);
        $this->assertArrayNotHasKey('bar', $props);
        $this->assertArrayNotHasKey('mergeProps', $page);
    }

    /**
     * XHR response.
     *
     * @return void
     */
    public function testXhrResponse(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', ['X-Inertia' => 'true']);

        $user = (object)['name' => 'Evgeny'];
        $page = $this->makePage($request, ['user' => $user]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('Evgeny', $page['props']['user']->name);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
    }

    /**
     * XHR response with deferred props includes deferred metadata.
     *
     * @return void
     */
    public function testXhrResponseWithDeferredPropsIncludesDeferredMetadata(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', ['X-Inertia' => 'true']);

        $page = $this->makePage($request, [
            'user' => ['name' => 'Evgeny'],
            'results' => new DeferProp(fn(): array => ['data' => ['item1', 'item2']], 'default'),
        ]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('Evgeny', $page['props']['user']['name']);
        $this->assertArrayNotHasKey('results', $page['props']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame(['default' => ['results']], $page['deferredProps']);
    }

    /**
     * Resource response.
     *
     * @return void
     */
    public function testResourceResponse(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', ['X-Inertia' => 'true']);

        $resource = new FakeResource(['name' => 'Evgeny']);

        $page = $this->makePage($request, ['user' => $resource]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('Evgeny', $page['props']['user']['name']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
    }

    /**
     * Optional callable resource response.
     *
     * @return void
     */
    public function testOptionalCallableResourceResponse(): void
    {
        $request = $this->makeRequest('/users', 'GET', ['X-Inertia' => 'true']);

        $page = $this->makePage($request, [
            'users' => fn(): array => [['name' => 'Evgeny']],
            'organizations' => fn(): array => [['name' => 'Inertia']],
        ], 'User/Index');

        $this->assertSame('User/Index', $page['component']);
        $this->assertSame('/users', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame(json_encode([['name' => 'Evgeny']]), (string)json_encode($page['props']['users']));
        $this->assertSame(json_encode([['name' => 'Inertia']]), (string)json_encode($page['props']['organizations']));
    }

    /**
     * Optional callable resource partial response.
     *
     * @return void
     */
    public function testOptionalCallableResourcePartialResponse(): void
    {
        $request = $this->makeRequest('/users', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Data' => 'users',
            'X-Inertia-Partial-Component' => 'User/Index',
        ]);

        $page = $this->makePage($request, [
            'users' => fn(): array => [['name' => 'Evgeny']],
            'organizations' => fn(): array => [['name' => 'Inertia']],
        ], 'User/Index');

        $this->assertSame('User/Index', $page['component']);
        $this->assertSame('/users', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertArrayNotHasKey('organizations', $page['props']);
        $this->assertSame(json_encode([['name' => 'Evgeny']]), (string)json_encode($page['props']['users']));
    }

    /**
     * Arrayable prop response.
     *
     * @return void
     */
    public function testArrayablePropResponse(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', ['X-Inertia' => 'true']);

        $resource = new FakeResource(['name' => 'Evgeny']);

        $page = $this->makePage($request, ['user' => $resource]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('Evgeny', $page['props']['user']['name']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
    }

    /**
     * Promise props are resolved.
     *
     * @return void
     */
    public function testPromisePropsAreResolved(): void
    {
        if (!interface_exists(PromiseInterface::class)) {
            $this->markTestSkipped('guzzlehttp/promises is not installed.');
        }

        $request = $this->makeRequest('/user/123', 'GET', ['X-Inertia' => 'true']);

        $user = (object)['name' => 'Evgeny'];

        $promise = new FulfilledPromise($user);

        $page = $this->makePage($request, ['user' => $promise]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('Evgeny', $page['props']['user']->name);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
    }

    /**
     * XHR partial response.
     *
     * @return void
     */
    public function testXhrPartialResponse(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'User/Edit',
            'X-Inertia-Partial-Data' => 'partial',
        ]);

        $user = (object)['name' => 'Evgeny'];
        $page = $this->makePage($request, ['user' => $user, 'partial' => 'partial-data']);

        $this->assertSame('partial-data', $page['props']['partial']);
        $this->assertArrayNotHasKey('user', $page['props']);
    }

    /**
     * Exclude props from partial response.
     *
     * @return void
     */
    public function testExcludePropsFromPartialResponse(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'User/Edit',
            'X-Inertia-Partial-Except' => 'partial',
        ]);

        $user = (object)['name' => 'Evgeny'];
        $page = $this->makePage($request, ['user' => $user, 'partial' => 'partial-data']);

        $this->assertSame('Evgeny', $page['props']['user']->name);
        $this->assertArrayNotHasKey('partial', $page['props']);
    }

    /**
     * Nested closures are resolved.
     *
     * @return void
     */
    public function testNestedClosuresAreResolved(): void
    {
        $request = $this->makeRequest('/user/123');

        $page = $this->makePage($request, [
            'auth' => [
                'user' => fn(): array => ['name' => 'Evgeny'],
                'token' => 'value',
            ],
        ]);

        $this->assertSame('Evgeny', $page['props']['auth']['user']['name']);
        $this->assertSame('value', $page['props']['auth']['token']);
    }

    /**
     * Double nested closures are resolved.
     *
     * @return void
     */
    public function testDoubleNestedClosuresAreResolved(): void
    {
        $request = $this->makeRequest('/user/123');

        $page = $this->makePage($request, [
            'auth' => fn(): array => [
                'user' => fn(): array => ['name' => 'Evgeny'],
                'token' => 'value',
            ],
        ]);

        $this->assertSame('Evgeny', $page['props']['auth']['user']['name']);
        $this->assertSame('value', $page['props']['auth']['token']);
    }

    /**
     * Nested optional prop inside closure is excluded.
     *
     * @return void
     */
    public function testNestedOptionalPropInsideClosureIsExcluded(): void
    {
        $request = $this->makeRequest('/user/123');

        $page = $this->makePage($request, [
            'auth' => fn(): array => [
                'user' => ['name' => 'Evgeny'],
                'pending' => Inertia::optional(fn(): string => 'secret'),
            ],
        ]);

        $this->assertSame('Evgeny', $page['props']['auth']['user']['name']);
        $this->assertArrayNotHasKey('pending', $page['props']['auth']);
    }

    /**
     * Nested partial props.
     *
     * @return void
     */
    public function testNestedPartialProps(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'User/Edit',
            'X-Inertia-Partial-Data' => 'auth.user,auth.refresh_token',
        ]);

        $page = $this->makePage($request, [
            'auth' => [
                'user' => new OptionalProp(fn(): array => [
                    'name' => 'Evgeny Tomenko',
                    'email' => 'evgeny@example.com',
                ]),
                'refresh_token' => 'value',
                'token' => 'value',
            ],
            'shared' => [
                'flash' => 'value',
            ],
        ]);

        $this->assertArrayNotHasKey('shared', $page['props']);
        $this->assertArrayNotHasKey('token', $page['props']['auth']);
        $this->assertSame('Evgeny Tomenko', $page['props']['auth']['user']['name']);
        $this->assertSame('evgeny@example.com', $page['props']['auth']['user']['email']);
        $this->assertSame('value', $page['props']['auth']['refresh_token']);
    }

    /**
     * Exclude nested props from partial response.
     *
     * @return void
     */
    public function testExcludeNestedPropsFromPartialResponse(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'User/Edit',
            'X-Inertia-Partial-Data' => 'auth',
            'X-Inertia-Partial-Except' => 'auth.user',
        ]);

        $page = $this->makePage($request, [
            'auth' => [
                'user' => new OptionalProp(fn(): array => [
                    'name' => 'Evgeny Tomenko',
                    'email' => 'evgeny@example.com',
                ]),
                'refresh_token' => 'value',
            ],
            'shared' => [
                'flash' => 'value',
            ],
        ]);

        $this->assertArrayNotHasKey('user', $page['props']['auth']);
        $this->assertArrayNotHasKey('shared', $page['props']);
        $this->assertSame('value', $page['props']['auth']['refresh_token']);
    }

    /**
     * Optional props are not included by default.
     *
     * @return void
     */
    public function testOptionalPropsAreNotIncludedByDefault(): void
    {
        $request = $this->makeRequest('/users', 'GET', ['X-Inertia' => 'true']);

        $optionalProp = new OptionalProp(fn(): string => 'An optional value');

        $page = $this->makePage($request, ['users' => [], 'optional' => $optionalProp], 'Users');

        $this->assertSame([], $page['props']['users']);
        $this->assertArrayNotHasKey('optional', $page['props']);
    }

    /**
     * Optional props are included in partial reload.
     *
     * @return void
     */
    public function testOptionalPropsAreIncludedInPartialReload(): void
    {
        $request = $this->makeRequest('/users', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Users',
            'X-Inertia-Partial-Data' => 'optional',
        ]);

        $optionalProp = new OptionalProp(fn(): string => 'An optional value');

        $page = $this->makePage($request, ['users' => [], 'optional' => $optionalProp], 'Users');

        $this->assertArrayNotHasKey('users', $page['props']);
        $this->assertSame('An optional value', $page['props']['optional']);
    }

    /**
     * Defer arrayable props are resolved in partial reload.
     *
     * @return void
     */
    public function testDeferArrayablePropsAreResolvedInPartialReload(): void
    {
        $request = $this->makeRequest('/users', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Users',
            'X-Inertia-Partial-Data' => 'defer',
        ]);

        $deferProp = new DeferProp(fn(): FakeResource => new FakeResource(['foo' => 'bar']));

        $page = $this->makePage($request, ['users' => [], 'defer' => $deferProp], 'Users');

        $this->assertArrayNotHasKey('users', $page['props']);
        $this->assertSame(['foo' => 'bar'], $page['props']['defer']);
    }

    /**
     * Always props are included on partial reload.
     *
     * @return void
     */
    public function testAlwaysPropsAreIncludedOnPartialReload(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'User/Edit',
            'X-Inertia-Partial-Data' => 'data',
        ]);

        $page = $this->makePage($request, [
            'user' => new OptionalProp(fn(): array => [
                'name' => 'Evgeny Tomenko',
                'email' => 'evgeny@example.com',
            ]),
            'data' => [
                'name' => 'Evgeny',
            ],
            'errors' => new AlwaysProp(fn(): array => [
                'name' => 'The email field is required.',
            ]),
        ]);

        $this->assertSame('The email field is required.', $page['props']['errors']['name']);
        $this->assertSame('Evgeny', $page['props']['data']['name']);
        $this->assertArrayNotHasKey('user', $page['props']);
    }

    /**
     * String function names are not invoked as callables.
     *
     * @return void
     */
    public function testStringFunctionNamesAreNotInvokedAsCallables(): void
    {
        $request = $this->makeRequest('/user/123');

        $page = $this->makePage($request, [
            'always' => new AlwaysProp('date'),
            'merge' => new MergeProp('trim'),
        ]);

        $this->assertSame('date', $page['props']['always']);
        $this->assertSame('trim', $page['props']['merge']);
    }

    /**
     * Inertia responsable objects.
     *
     * @return void
     */
    public function testInertiaResponsableObjects(): void
    {
        $request = $this->makeRequest('/user/123');

        $page = $this->makePage($request, [
            'foo' => 'bar',
            new class implements ProvidesInertiaProperties {
                /**
                 * Get the properties to be provided to Inertia.
                 *
                 * @param \Crustum\InertiaCakephp\Prop\RenderContext $context Render context
                 * @return iterable<string, mixed>
                 */
                public function toInertiaProperties(RenderContext $context): iterable
                {
                    return [
                        'baz' => 'qux',
                    ];
                }
            },
            'quux' => 'corge',
        ]);

        $this->assertSame('bar', $page['props']['foo']);
        $this->assertSame('qux', $page['props']['baz']);
        $this->assertSame('corge', $page['props']['quux']);
    }

    /**
     * Inertia response type prop.
     *
     * @return void
     */
    public function testInertiaResponseTypeProp(): void
    {
        $request = $this->makeRequest('/user/123');

        $this->inertia->share('items', ['foo']);
        $this->inertia->share('deep.foo.bar', ['foo']);

        $page = $this->makePage($request, [
            'items' => new MergeWithSharedProp(['bar']),
            'deep' => [
                'foo' => [
                    'bar' => new MergeWithSharedProp(['baz']),
                ],
            ],
        ]);

        $this->assertSame(['foo', 'bar'], $page['props']['items']);
        $this->assertSame(['foo', 'baz'], $page['props']['deep']['foo']['bar']);
    }

    /**
     * Top level dot props get unpacked.
     *
     * @return void
     */
    public function testTopLevelDotPropsGetUnpacked(): void
    {
        $props = [
            'auth' => [
                'user' => [
                    'name' => 'Evgeny Tomenko',
                ],
            ],
            'auth.user.can' => [
                'do.stuff' => true,
            ],
            'product' => ['name' => 'My example product'],
        ];

        $request = $this->makeRequest('/products/123', 'GET', ['X-Inertia' => 'true']);
        $page = $this->makePage($request, $props);

        $user = $page['props']['auth']['user'];
        $this->assertSame('Evgeny Tomenko', $user['name']);
        $this->assertTrue($user['can']['do.stuff']);
        $this->assertArrayNotHasKey('auth.user.can', $page['props']);
    }

    /**
     * Nested dot props do not get unpacked.
     *
     * @return void
     */
    public function testNestedDotPropsDoNotGetUnpacked(): void
    {
        $props = [
            'auth' => [
                'user.can' => [
                    'do.stuff' => true,
                ],
                'user' => [
                    'name' => 'Evgeny Tomenko',
                ],
            ],
            'product' => ['name' => 'My example product'],
        ];

        $request = $this->makeRequest('/products/123', 'GET', ['X-Inertia' => 'true']);
        $page = $this->makePage($request, $props);

        $auth = $page['props']['auth'];
        $this->assertSame('Evgeny Tomenko', $auth['user']['name']);
        $this->assertTrue($auth['user.can']['do.stuff']);
        $this->assertArrayNotHasKey('can', $auth);
    }

    /**
     * Props can be added using the with method.
     *
     * @return void
     */
    public function testPropsCanBeAddedUsingTheWithMethod(): void
    {
        $request = $this->makeRequest('/user/123');
        $page = new Page('User/Edit', [], [], 'app', '123');

        $page->with(['foo' => 'bar', 'baz' => 'qux'])
            ->with(['quux' => 'corge'])
            ->with(new class implements ProvidesInertiaProperties {
                /**
                 * Get the properties to be provided to Inertia.
                 *
                 * @param \Crustum\InertiaCakephp\Prop\RenderContext $context Render context
                 * @return iterable<string, mixed>
                 */
                public function toInertiaProperties(RenderContext $context): iterable
                {
                    return ['grault' => 'garply'];
                }
            });

        $data = $page->toArray($request);

        $this->assertSame('bar', $data['props']['foo']);
        $this->assertSame('qux', $data['props']['baz']);
        $this->assertSame('corge', $data['props']['quux']);
        $this->assertSame('garply', $data['props']['grault']);
    }

    /**
     * Once props are always resolved on initial page load.
     *
     * @return void
     */
    public function testOncePropsAreAlwaysResolvedOnInitialPageLoad(): void
    {
        $request = $this->makeRequest('/user/123');

        $page = $this->makePage($request, ['foo' => Inertia::once(fn(): string => 'bar')]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('bar', $page['props']['foo']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertArrayNotHasKey('clearHistory', $page);
        $this->assertArrayNotHasKey('encryptHistory', $page);
        $this->assertSame(['foo' => ['prop' => 'foo', 'expiresAt' => null]], $page['onceProps']);
    }

    /**
     * Fresh once props are included on initial page load.
     *
     * @return void
     */
    public function testFreshOncePropsAreIncludedOnInitialPageLoad(): void
    {
        $request = $this->makeRequest('/user/123');

        $page = $this->makePage($request, ['foo' => Inertia::once(fn(): string => 'bar')->fresh()]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('bar', $page['props']['foo']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertArrayHasKey('onceProps', $page);
        $this->assertSame(['foo' => ['prop' => 'foo', 'expiresAt' => null]], $page['onceProps']);
    }

    /**
     * Once props are resolved with a custom key and ttl value.
     *
     * @return void
     */
    public function testOncePropsAreResolvedWithACustomKeyAndTtlValue(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', ['X-Inertia' => 'true']);

        $before = time() + 60;
        $page = $this->makePage($request, [
            'foo' => Inertia::once(fn(): string => 'bar')->as('baz')->until(60),
        ]);
        $after = time() + 60;

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('bar', $page['props']['foo']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame('baz', array_key_first($page['onceProps']));
        $this->assertSame('foo', $page['onceProps']['baz']['prop']);
        $this->assertGreaterThanOrEqual($before * 1000, $page['onceProps']['baz']['expiresAt']);
        $this->assertLessThanOrEqual($after * 1000 + 1000, $page['onceProps']['baz']['expiresAt']);
    }

    /**
     * Once props are not resolved on subsequent requests when they are in the once props header.
     *
     * @return void
     */
    public function testOncePropsAreNotResolvedOnSubsequentRequestsWhenTheyAreInTheOncePropsHeader(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Except-Once-Props' => 'foo',
        ]);

        $page = $this->makePage($request, ['foo' => Inertia::once(fn(): string => 'bar')]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertArrayNotHasKey('foo', $page['props']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame(['foo' => ['prop' => 'foo', 'expiresAt' => null]], $page['onceProps']);
    }

    /**
     * Once props are resolved on subsequent requests when the once props header is missing.
     *
     * @return void
     */
    public function testOncePropsAreResolvedOnSubsequentRequestsWhenTheOncePropsHeaderIsMissing(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', ['X-Inertia' => 'true']);

        $page = $this->makePage($request, ['foo' => Inertia::once(fn(): string => 'bar')]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('bar', $page['props']['foo']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame(['foo' => ['prop' => 'foo', 'expiresAt' => null]], $page['onceProps']);
    }

    /**
     * Once props are resolved on subsequent requests when they are not in the once props header.
     *
     * @return void
     */
    public function testOncePropsAreResolvedOnSubsequentRequestsWhenTheyAreNotInTheOncePropsHeader(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Except-Once-Props' => 'baz',
        ]);

        $page = $this->makePage($request, ['foo' => Inertia::once(fn(): string => 'bar')]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('bar', $page['props']['foo']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame(['foo' => ['prop' => 'foo', 'expiresAt' => null]], $page['onceProps']);
    }

    /**
     * Once props are resolved on partial requests without only or except.
     *
     * @return void
     */
    public function testOncePropsAreResolvedOnPartialRequestsWithoutOnlyOrExcept(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'User/Edit',
            'X-Inertia-Partial-Data' => 'foo',
            'X-Inertia-Except-Once-Props' => 'foo',
        ]);

        $page = $this->makePage($request, ['foo' => Inertia::once(fn(): string => 'bar')]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('bar', $page['props']['foo']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame(['foo' => ['prop' => 'foo', 'expiresAt' => null]], $page['onceProps']);
    }

    /**
     * Once props are resolved on partial requests when included in only headers.
     *
     * @return void
     */
    public function testOncePropsAreResolvedOnPartialRequestsWhenIncludedInOnlyHeaders(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'User/Edit',
            'X-Inertia-Partial-Data' => 'foo',
            'X-Inertia-Except-Once-Props' => 'foo',
        ]);

        $page = $this->makePage($request, [
            'foo' => Inertia::once(fn(): string => 'bar'),
            'baz' => Inertia::once(fn(): string => 'qux'),
        ]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('bar', $page['props']['foo']);
        $this->assertArrayNotHasKey('baz', $page['props']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame([
            'foo' => ['prop' => 'foo', 'expiresAt' => null],
        ], $page['onceProps']);
    }

    /**
     * Once props are not resolved on partial requests when excluded in except headers.
     *
     * @return void
     */
    public function testOncePropsAreNotResolvedOnPartialRequestsWhenExcludedInExceptHeaders(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'User/Edit',
            'X-Inertia-Partial-Except' => 'foo',
            'X-Inertia-Except-Once-Props' => 'foo',
        ]);

        $page = $this->makePage($request, [
            'foo' => Inertia::once(fn(): string => 'bar'),
            'baz' => Inertia::once(fn(): string => 'qux'),
        ]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertArrayNotHasKey('foo', $page['props']);
        $this->assertSame('qux', $page['props']['baz']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame([
            'baz' => ['prop' => 'baz', 'expiresAt' => null],
        ], $page['onceProps']);
    }

    /**
     * Fresh props are resolved even when in except once props header.
     *
     * @return void
     */
    public function testFreshPropsAreResolvedEvenWhenInExceptOncePropsHeader(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Except-Once-Props' => 'foo',
        ]);

        $page = $this->makePage($request, ['foo' => Inertia::once(fn(): string => 'bar')->fresh()]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('bar', $page['props']['foo']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertSame([
            'foo' => ['prop' => 'foo', 'expiresAt' => null],
        ], $page['onceProps']);
    }

    /**
     * Fresh props are not excluded while once props are excluded.
     *
     * @return void
     */
    public function testFreshPropsAreNotExcludedWhileOncePropsAreExcluded(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Except-Once-Props' => 'foo,baz',
        ]);

        $page = $this->makePage($request, [
            'foo' => Inertia::once(fn(): string => 'bar'),
            'baz' => Inertia::once(fn(): string => 'qux')->fresh(),
        ]);

        $this->assertArrayNotHasKey('foo', $page['props']);
        $this->assertSame('qux', $page['props']['baz']);
    }

    /**
     * Defer props that are once and already loaded are excluded.
     *
     * @return void
     */
    public function testDeferPropsThatAreOnceAndAlreadyLoadedAreExcluded(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Except-Once-Props' => 'defer',
        ]);

        $page = $this->makePage($request, [
            'defer' => Inertia::defer(fn(): string => 'value')->once(),
        ]);

        $this->assertArrayNotHasKey('defer', $page['props']);
        $this->assertArrayNotHasKey('deferredProps', $page);
        $this->assertSame([
            'defer' => ['prop' => 'defer', 'expiresAt' => null],
        ], $page['onceProps']);
    }

    /**
     * Defer props that are once and already loaded not excluded when explicitly requested.
     *
     * @return void
     */
    public function testDeferPropsThatAreOnceAndAlreadyLoadedNotExcludedWhenExplicitlyRequested(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'User/Edit',
            'X-Inertia-Partial-Data' => 'defer',
            'X-Inertia-Except-Once-Props' => 'defer',
        ]);

        $page = $this->makePage($request, [
            'defer' => Inertia::defer(fn(): string => 'value')->once(),
        ]);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('value', $page['props']['defer']);
        $this->assertSame('/user/123', $page['url']);
        $this->assertSame('123', $page['version']);
        $this->assertArrayNotHasKey('deferredProps', $page);
        $this->assertSame([
            'defer' => ['prop' => 'defer', 'expiresAt' => null],
        ], $page['onceProps']);
    }

    /**
     * Responsable with invalid key.
     *
     * @return void
     */
    public function testResponsableWithInvalidKey(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', ['X-Inertia' => 'true']);

        $resource = new FakeResource(["\x00*\x00_invalid_key" => 'for object']);

        $page = $this->makePage($request, ['resource' => $resource]);

        $this->assertSame(
            ["\x00*\x00_invalid_key" => 'for object'],
            $page['props']['resource'],
        );
    }

    /**
     * Page url doesnt double up.
     *
     * @return void
     */
    public function testThePageUrlDoesntDoubleUp(): void
    {
        $request = $this->makeRequest('/subpath/product/123', 'GET', ['X-Inertia' => 'true']);

        $page = $this->makePage($request, [], 'Product/Show');

        $this->assertSame('/subpath/product/123', $page['url']);
    }

    /**
     * Trailing slashes in a url are preserved.
     *
     * @return void
     */
    public function testTrailingSlashesInAUrlArePreserved(): void
    {
        $request = $this->makeRequest('/users/', 'GET', ['X-Inertia' => 'true']);

        $page = $this->makePage($request, [], 'User/Index');

        $this->assertSame('/users/', $page['url']);
    }

    /**
     * Trailing slashes in a url with query parameters are preserved.
     *
     * @return void
     */
    public function testTrailingSlashesInAUrlWithQueryParametersArePreserved(): void
    {
        $request = $this->makeRequest('/users/?page=1&sort=name', 'GET', ['X-Inertia' => 'true']);

        $page = $this->makePage($request, [], 'User/Index');

        $this->assertSame('/users/?page=1&sort=name', $page['url']);
    }

    /**
     * Url without trailing slash is resolved correctly.
     *
     * @return void
     */
    public function testAUrlWithoutTrailingSlashIsResolvedCorrectly(): void
    {
        $request = $this->makeRequest('/users', 'GET', ['X-Inertia' => 'true']);

        $page = $this->makePage($request, [], 'User/Index');

        $this->assertSame('/users', $page['url']);
    }

    /**
     * Url without trailing slash and query parameters is resolved correctly.
     *
     * @return void
     */
    public function testAUrlWithoutTrailingSlashAndQueryParametersIsResolvedCorrectly(): void
    {
        $request = $this->makeRequest('/users?page=1&sort=name', 'GET', ['X-Inertia' => 'true']);

        $page = $this->makePage($request, [], 'User/Index');

        $this->assertSame('/users?page=1&sort=name', $page['url']);
    }

    /**
     * Deferred props from provides inertia properties are included in deferred props metadata.
     *
     * @return void
     */
    public function testDeferredPropsFromProvidesInertiaPropertiesAreIncludedInDeferredPropsMetadata(): void
    {
        $request = $this->makeRequest('/user/123');

        $page = $this->makePage($request, [
            'user' => ['name' => 'Evgeny'],
            new class implements ProvidesInertiaProperties {
                /**
                 * Get the properties to be provided to Inertia.
                 *
                 * @param \Crustum\InertiaCakephp\Prop\RenderContext $context Render context
                 * @return iterable<string, mixed>
                 */
                public function toInertiaProperties(RenderContext $context): iterable
                {
                    return [
                        'foo' => new DeferProp(fn(): string => 'bar', 'default'),
                    ];
                }
            },
        ]);

        $this->assertSame('Evgeny', $page['props']['user']['name']);
        $this->assertArrayNotHasKey('foo', $page['props']);
        $this->assertSame([
            'default' => ['foo'],
        ], $page['deferredProps']);
    }

    /**
     * Deferred props from provides inertia properties with multiple groups.
     *
     * @return void
     */
    public function testDeferredPropsFromProvidesInertiaPropertiesWithMultipleGroups(): void
    {
        $request = $this->makeRequest('/user/123');

        $page = $this->makePage($request, [
            'user' => ['name' => 'Evgeny'],
            new class implements ProvidesInertiaProperties {
                /**
                 * Get the properties to be provided to Inertia.
                 *
                 * @param \Crustum\InertiaCakephp\Prop\RenderContext $context Render context
                 * @return iterable<string, mixed>
                 */
                public function toInertiaProperties(RenderContext $context): iterable
                {
                    return [
                        'foo' => new DeferProp(fn(): string => 'foo value', 'default'),
                        'bar' => new DeferProp(fn(): string => 'bar value', 'custom'),
                    ];
                }
            },
        ]);

        $this->assertSame('Evgeny', $page['props']['user']['name']);
        $this->assertArrayNotHasKey('foo', $page['props']);
        $this->assertArrayNotHasKey('bar', $page['props']);
        $this->assertSame([
            'default' => ['foo'],
            'custom' => ['bar'],
        ], $page['deferredProps']);
    }

    /**
     * Deferred props from provides inertia properties can be loaded via partial request.
     *
     * @return void
     */
    public function testDeferredPropsFromProvidesInertiaPropertiesCanBeLoadedViaPartialRequest(): void
    {
        $request = $this->makeRequest('/user/123', 'GET', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'User/Edit',
            'X-Inertia-Partial-Data' => 'foo',
        ]);

        $page = $this->makePage($request, [
            'user' => ['name' => 'Evgeny'],
            new class implements ProvidesInertiaProperties {
                /**
                 * Get the properties to be provided to Inertia.
                 *
                 * @param \Crustum\InertiaCakephp\Prop\RenderContext $context Render context
                 * @return iterable<string, mixed>
                 */
                public function toInertiaProperties(RenderContext $context): iterable
                {
                    return [
                        'foo' => new DeferProp(fn(): string => 'bar', 'default'),
                    ];
                }
            },
        ]);

        $this->assertSame('bar', $page['props']['foo']);
        $this->assertArrayNotHasKey('user', $page['props']);
    }

    /**
     * Merge props from provides inertia properties are included in merge props metadata.
     *
     * @return void
     */
    public function testMergePropsFromProvidesInertiaPropertiesAreIncludedInMergePropsMetadata(): void
    {
        $request = $this->makeRequest('/user/123');

        $page = $this->makePage($request, [
            'user' => ['name' => 'Evgeny'],
            new class implements ProvidesInertiaProperties {
                /**
                 * Get the properties to be provided to Inertia.
                 *
                 * @param \Crustum\InertiaCakephp\Prop\RenderContext $context Render context
                 * @return iterable<string, mixed>
                 */
                public function toInertiaProperties(RenderContext $context): iterable
                {
                    return [
                        'foo' => new MergeProp('foo value'),
                    ];
                }
            },
        ]);

        $this->assertSame('Evgeny', $page['props']['user']['name']);
        $this->assertSame('foo value', $page['props']['foo']);
        $this->assertSame(['foo'], $page['mergeProps']);
    }

    /**
     * Once props from provides inertia properties are included in once props metadata.
     *
     * @return void
     */
    public function testOncePropsFromProvidesInertiaPropertiesAreIncludedInOncePropsMetadata(): void
    {
        $request = $this->makeRequest('/user/123');

        $page = $this->makePage($request, [
            'user' => ['name' => 'Evgeny'],
            new class implements ProvidesInertiaProperties {
                /**
                 * Get the properties to be provided to Inertia.
                 *
                 * @param \Crustum\InertiaCakephp\Prop\RenderContext $context Render context
                 * @return iterable<string, mixed>
                 */
                public function toInertiaProperties(RenderContext $context): iterable
                {
                    return [
                        'foo' => Inertia::once(fn(): string => 'bar'),
                    ];
                }
            },
        ]);

        $this->assertSame('Evgeny', $page['props']['user']['name']);
        $this->assertSame('bar', $page['props']['foo']);
        $this->assertSame(['foo' => ['prop' => 'foo', 'expiresAt' => null]], $page['onceProps']);
    }

    /**
     * Deferred merge props from provides inertia properties include both metadata.
     *
     * @return void
     */
    public function testDeferredMergePropsFromProvidesInertiaPropertiesIncludeBothMetadata(): void
    {
        $request = $this->makeRequest('/user/123');

        $page = $this->makePage($request, [
            'user' => ['name' => 'Evgeny'],
            new class implements ProvidesInertiaProperties {
                /**
                 * Get the properties to be provided to Inertia.
                 *
                 * @param \Crustum\InertiaCakephp\Prop\RenderContext $context Render context
                 * @return iterable<string, mixed>
                 */
                public function toInertiaProperties(RenderContext $context): iterable
                {
                    return [
                        'foo' => (new DeferProp(fn(): string => 'foo value', 'default'))->merge(),
                    ];
                }
            },
        ]);

        $this->assertSame('Evgeny', $page['props']['user']['name']);
        $this->assertArrayNotHasKey('foo', $page['props']);
        $this->assertSame([
            'default' => ['foo'],
        ], $page['deferredProps']);
        $this->assertSame(['foo'], $page['mergeProps']);
    }
}
