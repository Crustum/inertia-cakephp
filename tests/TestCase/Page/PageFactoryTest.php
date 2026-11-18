<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Page;

use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\Exception\ComponentNotFoundException;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Page\Page;
use Crustum\InertiaCakephp\Page\PageFactory;
use Crustum\InertiaCakephp\Prop\AlwaysProp;
use Crustum\InertiaCakephp\Prop\ArrayableInterface;
use Crustum\InertiaCakephp\Prop\DeferProp;
use Crustum\InertiaCakephp\Prop\MergeProp;
use Crustum\InertiaCakephp\Prop\OnceProp;
use Crustum\InertiaCakephp\Prop\OptionalProp;
use Crustum\InertiaCakephp\Prop\ScrollMetadata;
use Crustum\InertiaCakephp\Prop\ScrollProp;
use Crustum\InertiaCakephp\Support\Header;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use InvalidArgumentException;
use TestApp\Support\ExampleInertiaPropsProvider;
use TestApp\Support\IntBackedEnum;
use TestApp\Support\StringBackedEnum;
use TestApp\Support\UnitEnum;

/**
 * PageFactory test.
 */
class PageFactoryTest extends InertiaTestCase
{
    /**
     * Inertia request location returns 409 with the location header.
     *
     * @return void
     */
    public function testLocationResponseForInertiaRequests(): void
    {
        $request = $this->makeRequest('/', 'GET', [Header::INERTIA => 'true']);

        $response = (new PageFactory())->location('https://inertiajs.com', $request);

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame('https://inertiajs.com', $response->getHeaderLine(Header::LOCATION));
    }

    /**
     * Non-Inertia location returns a redirect.
     *
     * @return void
     */
    public function testLocationResponseForNonInertiaRequests(): void
    {
        $request = $this->makeRequest('/');

        $response = (new PageFactory())->location('https://inertiajs.com', $request);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('https://inertiajs.com', $response->getHeaderLine('Location'));
    }

    /**
     * Inertia location accepts a redirect response.
     *
     * @return void
     */
    public function testLocationResponseForInertiaRequestsUsingRedirectResponse(): void
    {
        $request = $this->makeRequest('/', 'GET', [Header::INERTIA => 'true']);
        $redirect = (new Response())->withStatus(302)->withLocation('https://inertiajs.com');

        $response = (new PageFactory())->location($redirect, $request);

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame('https://inertiajs.com', $response->getHeaderLine(Header::LOCATION));
    }

    /**
     * Non-Inertia location accepts a redirect response.
     *
     * @return void
     */
    public function testLocationResponseForNonInertiaRequestsUsingRedirectResponse(): void
    {
        $request = $this->makeRequest('/');
        $redirect = (new Response())->withStatus(302)->withLocation('https://inertiajs.com');

        $response = (new PageFactory())->location($redirect, $request);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('https://inertiajs.com', $response->getHeaderLine('Location'));
    }

    /**
     * Location redirects are not modified.
     *
     * @return void
     */
    public function testLocationRedirectsAreNotModified(): void
    {
        $request = $this->makeRequest('/');
        $response = (new PageFactory())->location('/foo', $request);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('/foo', $response->getHeaderLine('Location'));
    }

    /**
     * Version can be a closure.
     *
     * @return void
     */
    public function testTheVersionCanBeAClosure(): void
    {
        $this->inertia->version(fn(): string => hash('xxh128', 'Inertia'));

        $this->assertSame(hash('xxh128', 'Inertia'), $this->inertia->getVersion());
    }

    /**
     * URL can be resolved with a custom resolver.
     *
     * @return void
     */
    public function testTheUrlCanBeResolvedWithACustomResolver(): void
    {
        $this->inertia->resolveUrlUsing(function (ServerRequest $request): string {
            $this->assertInstanceOf(ServerRequest::class, $request);

            return '/my-custom-url';
        });

        $page = $this->inertia->render('User/Edit')->toArray($this->makeRequest());

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame('/my-custom-url', $page['url']);
    }

    /**
     * Shared data can be shared from anywhere.
     *
     * @return void
     */
    public function testSharedDataCanBeSharedFromAnywhere(): void
    {
        $this->inertia->share('foo', 'bar');

        $page = $this->inertia->render('User/Edit')->toArray($this->makeRequest());

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame(['foo' => 'bar'], $page['props']);
    }

    /**
     * Dot props are merged from shared.
     *
     * @return void
     */
    public function testDotPropsAreMergedFromShared(): void
    {
        $this->inertia->share('auth.user', ['name' => 'Evgeny']);

        $page = $this->inertia->render('User/Edit', [
            'auth.user.can.create_group' => false,
        ])->toArray($this->makeRequest());

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame([
            'auth' => [
                'user' => [
                    'name' => 'Evgeny',
                    'can' => [
                        'create_group' => false,
                    ],
                ],
            ],
        ], $page['props']);
    }

    /**
     * Shared closures resolve the request.
     *
     * @return void
     */
    public function testSharedDataCanResolveClosureArguments(): void
    {
        $this->inertia->share('query', fn(ServerRequest $request): array => $request->getQueryParams());

        $page = $this->inertia->render('User/Edit')->toArray($this->makeRequest('/?foo=bar'));

        $this->assertSame(['query' => ['foo' => 'bar']], $page['props']);
    }

    /**
     * Dot props with callbacks are merged from shared.
     *
     * @return void
     */
    public function testDotPropsWithCallbacksAreMergedFromShared(): void
    {
        $this->inertia->share('auth.user', fn(): array => ['name' => 'Evgeny']);

        $page = $this->inertia->render('User/Edit', [
            'auth.user.can.create_group' => false,
        ])->toArray($this->makeRequest());

        $this->assertSame([
            'auth' => [
                'user' => [
                    'name' => 'Evgeny',
                    'can' => [
                        'create_group' => false,
                    ],
                ],
            ],
        ], $page['props']);
    }

    /**
     * Shared data can be flushed.
     *
     * @return void
     */
    public function testCanFlushSharedData(): void
    {
        Inertia::share('foo', 'bar');
        $this->assertSame(['foo' => 'bar'], Inertia::getShared());
        Inertia::flushShared();
        $this->assertSame([], Inertia::getShared());
    }

    /**
     * Deferred prop can be created.
     *
     * @return void
     */
    public function testCanCreateDeferredProp(): void
    {
        $deferredProp = $this->inertia->defer(fn(): string => 'A deferred value');

        $this->assertInstanceOf(DeferProp::class, $deferredProp);
        $this->assertSame('default', $deferredProp->group());
    }

    /**
     * Deferred prop can be created with a custom group.
     *
     * @return void
     */
    public function testCanCreateDeferredPropWithCustomGroup(): void
    {
        $deferredProp = $this->inertia->defer(fn(): string => 'A deferred value', 'foo');

        $this->assertInstanceOf(DeferProp::class, $deferredProp);
        $this->assertSame('foo', $deferredProp->group());
    }

    /**
     * Merged prop can be created.
     *
     * @return void
     */
    public function testCanCreateMergedProp(): void
    {
        $mergedProp = $this->inertia->merge(fn(): string => 'A merged value');

        $this->assertInstanceOf(MergeProp::class, $mergedProp);
    }

    /**
     * Deep merged prop can be created.
     *
     * @return void
     */
    public function testCanCreateDeepMergedProp(): void
    {
        $mergedProp = $this->inertia->deepMerge(fn(): string => 'A merged value');

        $this->assertInstanceOf(MergeProp::class, $mergedProp);
    }

    /**
     * Deferred and merged prop can be created.
     *
     * @return void
     */
    public function testCanCreateDeferredAndMergedProp(): void
    {
        $deferredProp = $this->inertia->defer(fn(): string => 'A deferred + merged value')->merge();

        $this->assertInstanceOf(DeferProp::class, $deferredProp);
    }

    /**
     * Deferred and deep merged prop can be created.
     *
     * @return void
     */
    public function testCanCreateDeferredAndDeepMergedProp(): void
    {
        $deferredProp = $this->inertia->defer(fn(): string => 'A deferred + merged value')->deepMerge();

        $this->assertInstanceOf(DeferProp::class, $deferredProp);
    }

    /**
     * Optional prop can be created.
     *
     * @return void
     */
    public function testCanCreateOptionalProp(): void
    {
        $optionalProp = $this->inertia->optional(fn(): string => 'An optional value');

        $this->assertInstanceOf(OptionalProp::class, $optionalProp);
    }

    /**
     * Scroll prop can be created.
     *
     * @return void
     */
    public function testCanCreateScrollProp(): void
    {
        $data = ['item1', 'item2'];

        $scrollProp = $this->inertia->scroll($data);

        $this->assertInstanceOf(ScrollProp::class, $scrollProp);
        $this->assertSame($data, $scrollProp());
    }

    /**
     * Scroll prop can be created with a metadata provider.
     *
     * @return void
     */
    public function testCanCreateScrollPropWithMetadataProvider(): void
    {
        $data = ['item1', 'item2'];
        $metadataProvider = new ScrollMetadata('custom', 1, 3, 2);

        $scrollProp = $this->inertia->scroll($data, 'data', $metadataProvider);

        $this->assertInstanceOf(ScrollProp::class, $scrollProp);
        $this->assertSame($data, $scrollProp());
        $this->assertEquals([
            'pageName' => 'custom',
            'previousPage' => 1,
            'nextPage' => 3,
            'currentPage' => 2,
        ], $scrollProp->metadata());
    }

    /**
     * Once prop can be created.
     *
     * @return void
     */
    public function testCanCreateOnceProp(): void
    {
        $onceProp = $this->inertia->once(fn(): string => 'A once value');

        $this->assertInstanceOf(OnceProp::class, $onceProp);
    }

    /**
     * Deferred and once prop can be created.
     *
     * @return void
     */
    public function testCanCreateDeferredAndOnceProp(): void
    {
        $deferredProp = $this->inertia->defer(fn(): string => 'A deferred + once value')->once();

        $this->assertInstanceOf(DeferProp::class, $deferredProp);
        $this->assertTrue($deferredProp->shouldResolveOnce());
    }

    /**
     * Always prop can be created.
     *
     * @return void
     */
    public function testCanCreateAlwaysProp(): void
    {
        $alwaysProp = $this->inertia->always(fn(): string => 'An always value');

        $this->assertInstanceOf(AlwaysProp::class, $alwaysProp);
    }

    /**
     * Arrayable props are accepted.
     *
     * @return void
     */
    public function testWillAcceptArrayableProps(): void
    {
        $this->inertia->share('foo', 'bar');

        $page = $this->inertia->render('User/Edit', new class implements ArrayableInterface {
            /**
             * Get the instance as an array.
             *
             * @return array<string, mixed>
             */
            public function toArray(): array
            {
                return ['foo' => 'bar'];
            }
        })->toArray($this->makeRequest());

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame(['foo' => 'bar'], $page['props']);
    }

    /**
     * ProvidesInertiaProperties instances are accepted.
     *
     * @return void
     */
    public function testWillAcceptInstancesOfProvidesInertiaProps(): void
    {
        $page = $this->inertia->render('User/Edit', new ExampleInertiaPropsProvider([
            'foo' => 'bar',
        ]))->toArray($this->makeRequest());

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame(['foo' => 'bar'], $page['props']);
    }

    /**
     * Arrays containing ProvidesInertiaProperties are accepted in render.
     *
     * @return void
     */
    public function testWillAcceptArraysContainingProvidesInertiaPropsInRender(): void
    {
        $page = $this->inertia->render('User/Edit', [
            'regular' => 'prop',
            new ExampleInertiaPropsProvider([
                'from_object' => 'value',
            ]),
            'another' => 'normal_prop',
        ])->toArray($this->makeRequest());

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame([
            'regular' => 'prop',
            'from_object' => 'value',
            'another' => 'normal_prop',
        ], $page['props']);
    }

    /**
     * ProvidesInertiaProperties instances can be shared.
     *
     * @return void
     */
    public function testCanShareInstancesOfProvidesInertiaProps(): void
    {
        $this->inertia->share(new ExampleInertiaPropsProvider([
            'shared' => 'data',
        ]));

        $page = $this->inertia->render('User/Edit', [
            'regular' => 'prop',
        ])->toArray($this->makeRequest());

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame([
            'shared' => 'data',
            'regular' => 'prop',
        ], $page['props']);
    }

    /**
     * Arrays containing ProvidesInertiaProperties can be shared.
     *
     * @return void
     */
    public function testCanShareArraysContainingProvidesInertiaProps(): void
    {
        $this->inertia->share([
            'regular' => 'shared_prop',
            new ExampleInertiaPropsProvider([
                'from_object' => 'shared_value',
            ]),
        ]);

        $page = $this->inertia->render('User/Edit', [
            'component' => 'prop',
        ])->toArray($this->makeRequest());

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame([
            'regular' => 'shared_prop',
            'from_object' => 'shared_value',
            'component' => 'prop',
        ], $page['props']);
    }

    /**
     * Missing component throws when ensuring is enabled.
     *
     * @return void
     */
    public function testWillThrowExceptionIfComponentDoesNotExistWhenEnsuringIsEnabled(): void
    {
        Configure::write('InertiaCakephp.pages.ensure_pages_exist', true);

        $this->expectException(ComponentNotFoundException::class);
        $this->expectExceptionMessage('Inertia page component [foo] not found.');

        try {
            $this->inertia->render('foo');
        } finally {
            Configure::write('InertiaCakephp.pages.ensure_pages_exist', false);
        }
    }

    /**
     * Missing component does not throw when ensuring is disabled.
     *
     * @return void
     */
    public function testWillNotThrowExceptionIfComponentDoesNotExistWhenEnsuringIsDisabled(): void
    {
        Configure::write('InertiaCakephp.pages.ensure_pages_exist', false);

        $page = $this->inertia->render('foo');

        $this->assertInstanceOf(Page::class, $page);
    }

    /**
     * Component name can be resolved before rendering.
     *
     * @return void
     */
    public function testCanResolveComponentNameBeforeRendering(): void
    {
        $calledWith = null;

        $this->inertia->transformComponentUsing(static function (string $name) use (&$calledWith): string {
            $calledWith = $name;

            return "{$name}/Page";
        });

        $page = $this->inertia->render('Stubs/Example')->toArray($this->makeRequest());

        $this->assertSame('Stubs/Example/Page', $page['component']);
        $this->assertSame('Stubs/Example', $calledWith);
    }

    /**
     * Resolved component name is used for page existence checks.
     *
     * @return void
     */
    public function testResolvedComponentNameIsUsedForPageExistenceChecks(): void
    {
        $calledWith = null;
        $dir = TMP . 'inertia-pages' . DS . 'Stubs' . DS . 'Example';
        mkdir($dir, 0777, true);
        file_put_contents($dir . DS . 'Page.vue', '<template></template>');

        Configure::write('InertiaCakephp.pages.ensure_pages_exist', true);
        Configure::write('InertiaCakephp.pages.paths', [TMP . 'inertia-pages']);

        try {
            $this->inertia->transformComponentUsing(static function (string $name) use (&$calledWith): string {
                $calledWith = $name;

                return "{$name}/Page";
            });

            $page = $this->inertia->render('Stubs/Example')->toArray($this->makeRequest());

            $this->assertSame('Stubs/Example/Page', $page['component']);
            $this->assertSame('Stubs/Example', $calledWith);
        } finally {
            unlink($dir . DS . 'Page.vue');
            rmdir($dir);
            rmdir(dirname($dir));
            rmdir(TMP . 'inertia-pages');
            Configure::write('InertiaCakephp.pages.ensure_pages_exist', false);
            Configure::delete('InertiaCakephp.pages.paths');
        }
    }

    /**
     * Render accepts a backed enum.
     *
     * @return void
     */
    public function testRenderAcceptsBackedEnum(): void
    {
        $page = $this->inertia->render(StringBackedEnum::UsersIndex);

        $this->assertInstanceOf(Page::class, $page);
        $this->assertSame('UsersPage/Index', $page->getComponent());
    }

    /**
     * Render accepts a unit enum.
     *
     * @return void
     */
    public function testRenderAcceptsUnitEnum(): void
    {
        $page = $this->inertia->render(UnitEnum::Index);

        $this->assertInstanceOf(Page::class, $page);
        $this->assertSame('Index', $page->getComponent());
    }

    /**
     * Render throws for non-string backed enums.
     *
     * @return void
     */
    public function testRenderThrowsForNonStringBackedEnum(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->inertia->render(IntBackedEnum::Zero);
    }

    /**
     * ShareOnce shares a once prop.
     *
     * @return void
     */
    public function testShareOnceSharesAOnceProp(): void
    {
        $this->inertia->shareOnce('settings', fn(): array => ['theme' => 'dark']);

        $page = $this->inertia->render('User/Edit')->toArray($this->makeRequest());

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame(['settings' => ['theme' => 'dark']], $page['props']);
        $this->assertSame([
            'settings' => [
                'prop' => 'settings',
                'expiresAt' => null,
            ],
        ], $page['onceProps']);
    }

    /**
     * ShareOnce is chainable.
     *
     * @return void
     */
    public function testShareOnceIsChainable(): void
    {
        $prop = $this->inertia->shareOnce('settings', fn(): array => ['theme' => 'dark'])
            ->as('app-settings')
            ->until(60);

        $this->assertInstanceOf(OnceProp::class, $prop);

        $page = $this->inertia->render('User/Edit')->toArray($this->makeRequest());

        $this->assertArrayHasKey('onceProps', $page);
        $this->assertArrayHasKey('app-settings', $page['onceProps']);
        $this->assertSame('settings', $page['onceProps']['app-settings']['prop']);
        $this->assertNotNull($page['onceProps']['app-settings']['expiresAt']);
    }

    /**
     * Forcefully refreshing a once prop includes it in once props.
     *
     * @return void
     */
    public function testForcefullyRefreshingAOncePropIncludesItInOnceProps(): void
    {
        $page = $this->inertia->render('User/Edit', [
            'settings' => $this->inertia->once(fn(): array => ['theme' => 'dark'])->fresh(),
        ])->toArray($this->makeRequest());

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame(['settings' => ['theme' => 'dark']], $page['props']);
        $this->assertSame([
            'settings' => ['prop' => 'settings', 'expiresAt' => null],
        ], $page['onceProps']);
    }

    /**
     * Once prop is included in once props by default.
     *
     * @return void
     */
    public function testOncePropIsIncludedInOncePropsByDefault(): void
    {
        $page = $this->inertia->render('User/Edit', [
            'settings' => $this->inertia->once(fn(): array => ['theme' => 'dark']),
        ])->toArray($this->makeRequest());

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame(['settings' => ['theme' => 'dark']], $page['props']);
        $this->assertSame([
            'settings' => [
                'prop' => 'settings',
                'expiresAt' => null,
            ],
        ], $page['onceProps']);
    }

    /**
     * Flash data is flashed to the session on redirect.
     *
     * @return void
     */
    public function testFlashDataIsFlashedToSessionOnRedirect(): void
    {
        $request = $this->makeRequest('/flash-test', 'POST', [], []);

        $response = $this->inertia->flash(['message' => 'Success!'], null, $request)->back($request);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(['message' => 'Success!'], $request->getSession()->read('inertia.flash_data'));
    }

    /**
     * Render with flash includes flash in the page.
     *
     * @return void
     */
    public function testRenderWithFlashIncludesFlashInPage(): void
    {
        $request = $this->makeRequest('/flash-test', 'POST', ['X-Inertia' => 'true']);

        $page = $this->inertia->flash('type', 'success', $request)
            ->render('User/Edit', ['user' => 'Evgeny']);

        $page->flash(['message' => 'User updated!']);

        $data = $page->toArray($request);

        $this->assertSame('User/Edit', $data['component']);
        $this->assertSame(['user' => 'Evgeny'], $data['props']);
        $this->assertSame([
            'message' => 'User updated!',
            'type' => 'success',
        ], $data['flash']);

        $this->assertNull($request->getSession()->read('inertia.flash_data'));
    }

    /**
     * Big integers in flash data are wrapped when enabled.
     *
     * @return void
     */
    public function testBigIntegersInFlashDataAreWrappedWhenEnabled(): void
    {
        Configure::write('InertiaCakephp.preserve_big_integers', true);

        try {
            $request = $this->makeRequest('/flash-big-integer', 'POST', ['X-Inertia' => 'true']);

            $page = $this->inertia->flash('id', 900719925474099988, $request)
                ->flash('safe', 42, $request)
                ->render('User/Edit');

            $data = $page->toArray($request);

            $this->assertSame([
                'id' => ['$bigint' => '900719925474099988'],
                'safe' => 42,
            ], $data['flash']);
        } finally {
            Configure::write('InertiaCakephp.preserve_big_integers', false);
        }
    }

    /**
     * Big integers in flash data are untouched when disabled.
     *
     * @return void
     */
    public function testBigIntegersInFlashDataAreUntouchedWhenDisabled(): void
    {
        Configure::write('InertiaCakephp.preserve_big_integers', false);

        $request = $this->makeRequest('/flash-big-integer', 'POST', ['X-Inertia' => 'true']);

        $page = $this->inertia->flash('id', 900719925474099988, $request)
            ->render('User/Edit');

        $data = $page->toArray($request);

        $this->assertSame(['id' => 900719925474099988], $data['flash']);
    }

    /**
     * Big integers can be preserved for a single page.
     *
     * @return void
     */
    public function testBigIntegersCanBePreservedForASinglePage(): void
    {
        Configure::write('InertiaCakephp.preserve_big_integers', false);

        $page = $this->inertia->render('User/Edit', ['id' => 900719925474099988])
            ->preserveBigIntegers();

        $data = $page->toArray($this->makeRequest());

        $this->assertSame(['id' => ['$bigint' => '900719925474099988']], $data['props']);
        $this->assertTrue($data['preserveBigIntegers']);
    }

    /**
     * A single page can opt out of preserving big integers.
     *
     * @return void
     */
    public function testASinglePageCanOptOutOfPreservingBigIntegers(): void
    {
        Configure::write('InertiaCakephp.preserve_big_integers', true);

        try {
            $page = $this->inertia->render('User/Edit', ['id' => 900719925474099988])
                ->preserveBigIntegers(false);

            $data = $page->toArray($this->makeRequest());

            $this->assertSame(['id' => 900719925474099988], $data['props']);
            $this->assertArrayNotHasKey('preserveBigIntegers', $data);
        } finally {
            Configure::write('InertiaCakephp.preserve_big_integers', false);
        }
    }

    /**
     * Render without flash does not include the flash key.
     *
     * @return void
     */
    public function testRenderWithoutFlashDoesNotIncludeFlashKey(): void
    {
        $page = $this->inertia->render('User/Edit', ['user' => 'Evgeny'])
            ->toArray($this->makeRequest());

        $this->assertSame('User/Edit', $page['component']);
        $this->assertArrayNotHasKey('flash', $page);
    }

    /**
     * Multiple flash calls are merged.
     *
     * @return void
     */
    public function testMultipleFlashCallsAreMerged(): void
    {
        $request = $this->makeRequest('/create', 'POST', ['X-Inertia' => 'true']);

        $this->inertia->flash('foo', 'value1', $request);
        $this->inertia->flash('bar', 'value2', $request);

        $page = $this->inertia->render('User/Show')->toArray($request);

        $this->assertSame([
            'foo' => 'value1',
            'bar' => 'value2',
        ], $page['flash']);
    }

    /**
     * CakePHP FlashComponent stacks reach the page as toast + toasts.
     *
     * @return void
     */
    public function testCakeFlashStacksBecomeToastAndToasts(): void
    {
        $request = $this->makeRequest('/flash-cake', 'GET', [], [
            'Flash' => [
                'flash' => [
                    ['message' => 'Saved.', 'key' => 'flash', 'element' => 'flash/success', 'params' => []],
                    ['message' => 'Minor note.', 'key' => 'flash', 'element' => 'default', 'params' => []],
                ],
                'auth' => [
                    ['message' => 'Bad credentials.', 'key' => 'auth', 'element' => 'flash/error', 'params' => []],
                ],
            ],
        ]);

        $page = $this->inertia->render('User/Show')->toArray($request);

        $this->assertSame(['type' => 'info', 'message' => 'Minor note.'], $page['flash']['toast']);
        $this->assertSame([
            ['type' => 'success', 'message' => 'Saved.', 'bag' => 'flash'],
            ['type' => 'info', 'message' => 'Minor note.', 'bag' => 'flash'],
            ['type' => 'error', 'message' => 'Bad credentials.', 'bag' => 'auth'],
        ], $page['flash']['toasts']);
        $this->assertNull($request->getSession()->read('Flash'));
    }

    /**
     * Non-default bags do not produce a single toast.
     *
     * @return void
     */
    public function testCakeFlashWithoutDefaultBagHasNoToast(): void
    {
        $request = $this->makeRequest('/flash-cake', 'GET', [], [
            'Flash' => [
                'auth' => [
                    ['message' => 'Bad credentials.', 'key' => 'auth', 'element' => 'flash/error', 'params' => []],
                ],
            ],
        ]);

        $page = $this->inertia->render('User/Show')->toArray($request);

        $this->assertArrayNotHasKey('toast', $page['flash']);
        $this->assertSame(
            [['type' => 'error', 'message' => 'Bad credentials.', 'bag' => 'auth']],
            $page['flash']['toasts'],
        );
    }

    /**
     * Explicit flash keys win over derived FlashComponent messages.
     *
     * @return void
     */
    public function testExplicitFlashWinsOverCakeFlash(): void
    {
        $request = $this->makeRequest('/flash-cake', 'GET', [], [
            'Flash' => [
                'flash' => [
                    ['message' => 'Component says hi.', 'key' => 'flash', 'element' => 'flash/success', 'params' => []],
                ],
            ],
        ]);

        $page = $this->inertia
            ->flash(['toast' => ['type' => 'warning', 'message' => 'Deliberate.']], null, $request)
            ->render('User/Show')
            ->toArray($request);

        $this->assertSame(['type' => 'warning', 'message' => 'Deliberate.'], $page['flash']['toast']);
    }

    /**
     * Shared props tracking can be disabled.
     *
     * @return void
     */
    public function testSharedPropsTrackingCanBeDisabled(): void
    {
        Configure::write('InertiaCakephp.expose_shared_prop_keys', false);

        try {
            $this->inertia->share('app_name', 'My App');

            $page = $this->inertia->render('User/Edit')->toArray($this->makeRequest());

            $this->assertArrayNotHasKey('sharedProps', $page);
            $this->assertSame('My App', $page['props']['app_name']);
        } finally {
            Configure::write('InertiaCakephp.expose_shared_prop_keys', true);
        }
    }

    /**
     * Shared props metadata includes keys from share.
     *
     * @return void
     */
    public function testSharedPropsMetadataIncludesKeysFromShare(): void
    {
        $this->inertia->share('app_name', 'My App');

        $page = $this->inertia->render('User/Edit')->toArray($this->makeRequest());

        $this->assertSame(['app_name'], $page['sharedProps']);
    }

    /**
     * Shared props metadata includes dot notation keys as top level.
     *
     * @return void
     */
    public function testSharedPropsMetadataIncludesDotNotationKeysAsTopLevel(): void
    {
        $this->inertia->share('auth.user', ['name' => 'Evgeny']);

        $page = $this->inertia->render('User/Edit')->toArray($this->makeRequest());

        $this->assertSame(['auth'], $page['sharedProps']);
    }

    /**
     * Shared props metadata includes keys from share once.
     *
     * @return void
     */
    public function testSharedPropsMetadataIncludesKeysFromShareOnce(): void
    {
        $this->inertia->shareOnce('permissions', fn(): array => ['admin' => true]);

        $page = $this->inertia->render('User/Edit')->toArray($this->makeRequest());

        $this->assertSame(['permissions' => ['admin' => true]], $page['props']);
        $this->assertSame(['permissions'], $page['sharedProps']);
    }

    /**
     * Shared props metadata includes keys from providers.
     *
     * @return void
     */
    public function testSharedPropsMetadataIncludesKeysFromProvidesInertiaProperties(): void
    {
        $this->inertia->share(new ExampleInertiaPropsProvider([
            'app_name' => 'My App',
            'locale' => 'en',
        ]));

        $page = $this->inertia->render('User/Edit')->toArray($this->makeRequest());

        $this->assertSame([
            'app_name' => 'My App',
            'locale' => 'en',
        ], $page['props']);
        $this->assertSame(['app_name', 'locale'], $page['sharedProps']);
    }

    /**
     * Shared props metadata includes page specific override keys.
     *
     * @return void
     */
    public function testSharedPropsMetadataIncludesPageSpecificOverrideKeys(): void
    {
        $this->inertia->share('auth', ['user' => null]);

        $page = $this->inertia->render('User/Edit', [
            'auth' => ['user' => ['name' => 'Evgeny']],
        ])->toArray($this->makeRequest());

        $this->assertSame([
            'auth' => ['user' => ['name' => 'Evgeny']],
        ], $page['props']);
        $this->assertSame(['auth'], $page['sharedProps']);
    }

    /**
     * Shared props metadata with multiple share calls.
     *
     * @return void
     */
    public function testSharedPropsMetadataWithMultipleShareCalls(): void
    {
        $this->inertia->share('app_name', 'My App');
        $this->inertia->share('locale', 'en');
        $this->inertia->shareOnce('permissions', fn(): array => ['admin' => true]);

        $page = $this->inertia->render('User/Edit')->toArray($this->makeRequest());

        $this->assertSame(['app_name', 'locale', 'permissions'], $page['sharedProps']);
    }

    /**
     * Shared props metadata with array share.
     *
     * @return void
     */
    public function testSharedPropsMetadataWithArrayShare(): void
    {
        $this->inertia->share([
            'flash' => fn(): array => ['message' => 'Hello'],
            'auth' => fn(): array => ['user' => ['name' => 'Evgeny']],
        ]);

        $page = $this->inertia->render('User/Edit')->toArray($this->makeRequest());

        $this->assertSame(['flash', 'auth'], $page['sharedProps']);
    }

    /**
     * Shared props metadata includes already loaded once props.
     *
     * @return void
     */
    public function testSharedPropsMetadataIncludesAlreadyLoadedOnceProps(): void
    {
        $this->inertia->shareOnce('permissions', fn(): array => ['admin' => true]);

        $page = $this->inertia->render('User/Edit')->toArray($this->makeRequest(
            '/user/123',
            'GET',
            ['X-Inertia' => 'true', 'X-Inertia-Except-Once-Props' => 'permissions'],
        ));

        $this->assertArrayNotHasKey('permissions', $page['props']);
        $this->assertContains('permissions', $page['sharedProps']);
        $this->assertArrayHasKey('permissions', $page['onceProps']);
    }
}
