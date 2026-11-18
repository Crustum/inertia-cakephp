<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Prop;

use ArrayObject;
use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Page\Page;
use Crustum\InertiaCakephp\Prop\MergeProp;
use Crustum\InertiaCakephp\Prop\PropertyContext;
use Crustum\InertiaCakephp\Prop\ProvidesInertiaProperties;
use Crustum\InertiaCakephp\Prop\ProvidesInertiaProperty;
use Crustum\InertiaCakephp\Prop\ProvidesScrollMetadata;
use Crustum\InertiaCakephp\Prop\RenderContext;
use Crustum\InertiaCakephp\Prop\ScrollProp;
use DateTimeImmutable;
use JsonSerializable;
use RuntimeException;
use stdClass;
use TestApp\Support\UnitEnum;

/**
 * PropsResolver test.
 *
 * Devtools recorder tests live with P7; everything else is ported 1:1.
 */
class PropsResolverTest extends TestCase
{
    /**
     * Set up the shared factory.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        Inertia::setInstance(null);
    }

    /**
     * Resolve the given props and return the page data.
     *
     * @param \Cake\Http\ServerRequest $request Request
     * @param array<array-key, mixed> $props Props
     * @param bool $preserveBigIntegers Preserve big integers
     * @return array<string, mixed>
     */
    protected function makePage(ServerRequest $request, array $props, bool $preserveBigIntegers = false): array
    {
        $page = new Page('TestComponent', [], $props, 'app', '123', preserveBigIntegers: $preserveBigIntegers);

        return $page->toArray($request);
    }

    /**
     * Create a partial request for the given props.
     *
     * @param string $only Only header value
     * @return \Cake\Http\ServerRequest
     */
    protected function makePartialRequest(string $only): ServerRequest
    {
        return $this->makeRequest('/', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'TestComponent',
            'X-Inertia-Partial-Data' => $only,
        ]);
    }

    /**
     * Create a request.
     *
     * @param string $url URL
     * @param array<string, string> $headers Headers
     * @return \Cake\Http\ServerRequest
     */
    protected function makeRequest(string $url = '/', array $headers = []): ServerRequest
    {
        $request = new ServerRequest([
            'url' => $url,
            'environment' => ['REQUEST_METHOD' => 'GET'],
        ]);

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $request;
    }

    /**
     * Create a scroll metadata provider for testing.
     *
     * @return \Crustum\InertiaCakephp\Prop\ProvidesScrollMetadata
     */
    protected function makeScrollMetadata(): ProvidesScrollMetadata
    {
        return new class implements ProvidesScrollMetadata {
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
        };
    }

    /**
     * Nested closure is resolved.
     *
     * @return void
     */
    public function testNestedClosureIsResolved(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'auth' => fn(): array => ['user' => 'Evgeny'],
        ]);

        $this->assertSame('Evgeny', $page['props']['auth']['user']);
    }

    /**
     * Nested closure inside array is resolved.
     *
     * @return void
     */
    public function testNestedClosureInsideArrayIsResolved(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'auth' => [
                'user' => fn(): string => 'Evgeny',
            ],
        ]);

        $this->assertSame('Evgeny', $page['props']['auth']['user']);
    }

    /**
     * Nested provides inertia properties is resolved.
     *
     * @return void
     */
    public function testNestedProvidesInertiaPropertiesIsResolved(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'auth' => [
                new class implements ProvidesInertiaProperties {
                    /**
                     * Get the properties to be provided to Inertia.
                     *
                     * @param \Crustum\InertiaCakephp\Prop\RenderContext $context Render context
                     * @return iterable<string, mixed>
                     */
                    public function toInertiaProperties(RenderContext $context): iterable
                    {
                        return ['user' => 'Evgeny', 'role' => 'admin'];
                    }
                },
                'team' => 'Inertia',
            ],
        ]);

        $this->assertSame('Evgeny', $page['props']['auth']['user']);
        $this->assertSame('admin', $page['props']['auth']['role']);
        $this->assertSame('Inertia', $page['props']['auth']['team']);
    }

    /**
     * Nested provides inertia properties with prop types is resolved.
     *
     * @return void
     */
    public function testNestedProvidesInertiaPropertiesWithPropTypesIsResolved(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'auth' => [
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
                            'user' => 'Evgeny',
                            'permissions' => Inertia::optional(fn(): array => ['manage-users']),
                        ];
                    }
                },
            ],
        ]);

        $this->assertSame('Evgeny', $page['props']['auth']['user']);
        $this->assertArrayNotHasKey('permissions', $page['props']['auth']);
    }

    /**
     * Nested provides inertia properties with prop types on partial request is resolved.
     *
     * @return void
     */
    public function testNestedProvidesInertiaPropertiesWithPropTypesOnPartialRequestIsResolved(): void
    {
        $page = $this->makePage($this->makePartialRequest('auth.permissions'), [
            'auth' => [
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
                            'user' => 'Evgeny',
                            'permissions' => Inertia::optional(fn(): array => ['manage-users']),
                        ];
                    }
                },
            ],
        ]);

        $this->assertArrayNotHasKey('user', $page['props']['auth']);
        $this->assertSame(['manage-users'], $page['props']['auth']['permissions']);
    }

    /**
     * Nested always prop is resolved.
     *
     * @return void
     */
    public function testNestedAlwaysPropIsResolved(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'auth' => [
                'user' => Inertia::always(fn(): string => 'Evgeny'),
            ],
        ]);

        $this->assertSame('Evgeny', $page['props']['auth']['user']);
    }

    /**
     * Nested merge prop is resolved.
     *
     * @return void
     */
    public function testNestedMergePropIsResolved(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'feed' => [
                'posts' => new MergeProp([['id' => 1]]),
            ],
        ]);

        $this->assertSame([['id' => 1]], $page['props']['feed']['posts']);
    }

    /**
     * Nested once prop is resolved on initial load.
     *
     * @return void
     */
    public function testNestedOncePropIsResolvedOnInitialLoad(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'config' => [
                'locale' => Inertia::once(fn(): string => 'en'),
            ],
        ]);

        $this->assertSame('en', $page['props']['config']['locale']);
    }

    /**
     * Nested optional prop is excluded from initial load.
     *
     * @return void
     */
    public function testNestedOptionalPropIsExcludedFromInitialLoad(): void
    {
        $resolved = false;

        $page = $this->makePage($this->makeRequest(), [
            'auth' => [
                'user' => 'Evgeny',
                'permissions' => Inertia::optional(function () use (&$resolved): array {
                    $resolved = true;

                    return ['admin'];
                }),
            ],
        ]);

        $this->assertSame('Evgeny', $page['props']['auth']['user']);
        $this->assertArrayNotHasKey('permissions', $page['props']['auth']);
        $this->assertFalse($resolved);
    }

    /**
     * Nested defer prop is excluded from initial load.
     *
     * @return void
     */
    public function testNestedDeferPropIsExcludedFromInitialLoad(): void
    {
        $resolved = false;

        $page = $this->makePage($this->makeRequest(), [
            'auth' => [
                'user' => 'Evgeny',
                'notifications' => Inertia::defer(function () use (&$resolved): array {
                    $resolved = true;

                    return [];
                }),
            ],
        ]);

        $this->assertSame('Evgeny', $page['props']['auth']['user']);
        $this->assertArrayNotHasKey('notifications', $page['props']['auth']);
        $this->assertFalse($resolved);
    }

    /**
     * Rescued defer prop is omitted with metadata on partial request.
     *
     * @return void
     */
    public function testRescuedDeferPropIsOmittedAndMetadataOnPartialRequest(): void
    {
        $page = $this->makePage($this->makePartialRequest('auth.notifications'), [
            'auth' => [
                'notifications' => Inertia::defer(function (): void {
                    throw new RuntimeException('Rescue this deferred prop');
                }, rescue: true),
            ],
        ]);

        $this->assertArrayNotHasKey('notifications', $page['props']['auth']);
        $this->assertSame(['auth.notifications'], $page['rescuedProps']);
    }

    /**
     * Rescued defer prop is omitted when provides inertia property throws.
     *
     * @return void
     */
    public function testRescuedDeferPropIsOmittedWhenProvidesInertiaPropertyThrows(): void
    {
        $page = $this->makePage($this->makePartialRequest('stats'), [
            'stats' => Inertia::defer(fn(): ProvidesInertiaProperty => new class implements ProvidesInertiaProperty {
                /**
                 * Convert the instance to an Inertia property value.
                 *
                 * @param \Crustum\InertiaCakephp\Prop\PropertyContext $prop Property context
                 * @return mixed
                 */
                public function toInertiaProperty(PropertyContext $prop): mixed
                {
                    throw new RuntimeException('Failed to resolve stats');
                }
            }, rescue: true),
        ]);

        $this->assertArrayNotHasKey('stats', $page['props']);
        $this->assertSame(['stats'], $page['rescuedProps']);
    }

    /**
     * Excluded props are not resolved on initial load.
     *
     * @return void
     */
    public function testExcludedPropsAreNotResolvedOnInitialLoad(): void
    {
        $optionalResolved = false;
        $deferResolved = false;

        $page = $this->makePage($this->makeRequest(), [
            'name' => 'Evgeny',
            'permissions' => Inertia::optional(function () use (&$optionalResolved): array {
                $optionalResolved = true;

                return ['admin'];
            }),
            'notifications' => Inertia::defer(function () use (&$deferResolved): array {
                $deferResolved = true;

                return ['You have a new follower'];
            }),
        ]);

        $this->assertSame('Evgeny', $page['props']['name']);
        $this->assertArrayNotHasKey('permissions', $page['props']);
        $this->assertArrayNotHasKey('notifications', $page['props']);
        $this->assertFalse($optionalResolved);
        $this->assertFalse($deferResolved);
    }

    /**
     * Closure returning optional prop is excluded from initial load.
     *
     * @return void
     */
    public function testClosureReturningOptionalPropIsExcludedFromInitialLoad(): void
    {
        $resolved = false;

        $page = $this->makePage($this->makeRequest(), [
            'auth' => fn(): array => [
                'user' => 'Evgeny',
                'permissions' => Inertia::optional(function () use (&$resolved): array {
                    $resolved = true;

                    return ['admin'];
                }),
            ],
        ]);

        $this->assertSame('Evgeny', $page['props']['auth']['user']);
        $this->assertArrayNotHasKey('permissions', $page['props']['auth']);
        $this->assertFalse($resolved);
    }

    /**
     * Closure returning defer prop is excluded from initial load.
     *
     * @return void
     */
    public function testClosureReturningDeferPropIsExcludedFromInitialLoad(): void
    {
        $resolved = false;

        $page = $this->makePage($this->makeRequest(), [
            'auth' => fn(): array => [
                'user' => 'Evgeny',
                'notifications' => Inertia::defer(function () use (&$resolved): array {
                    $resolved = true;

                    return [];
                }),
            ],
        ]);

        $this->assertSame('Evgeny', $page['props']['auth']['user']);
        $this->assertArrayNotHasKey('notifications', $page['props']['auth']);
        $this->assertFalse($resolved);
    }

    /**
     * Closure returning merge prop resolves with metadata.
     *
     * @return void
     */
    public function testClosureReturningMergePropResolvesWithMetadata(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'posts' => fn(): MergeProp => new MergeProp([['id' => 1]]),
        ]);

        $this->assertSame([['id' => 1]], $page['props']['posts']);
        $this->assertSame(['posts'], $page['mergeProps']);
    }

    /**
     * Closure returning once prop resolves with metadata.
     *
     * @return void
     */
    public function testClosureReturningOncePropResolvesWithMetadata(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'locale' => fn() => Inertia::once(fn(): string => 'en'),
        ]);

        $this->assertSame('en', $page['props']['locale']);
        $this->assertSame(['locale' => ['prop' => 'locale', 'expiresAt' => null]], $page['onceProps']);
    }

    /**
     * Closure returning defer prop collects deferred and merge metadata.
     *
     * @return void
     */
    public function testClosureReturningDeferPropCollectsDeferredAndMergeMetadata(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'posts' => fn() => Inertia::defer(fn(): array => [['id' => 1]])->merge(),
        ]);

        $this->assertArrayNotHasKey('posts', $page['props']);
        $this->assertSame(['default' => ['posts']], $page['deferredProps']);
        $this->assertSame(['posts'], $page['mergeProps']);
    }

    /**
     * Nested optional prop is included on partial request.
     *
     * @return void
     */
    public function testNestedOptionalPropIsIncludedOnPartialRequest(): void
    {
        $page = $this->makePage($this->makePartialRequest('auth.permissions'), [
            'auth' => [
                'user' => 'Evgeny',
                'permissions' => Inertia::optional(fn(): array => ['admin']),
            ],
        ]);

        $this->assertSame(['admin'], $page['props']['auth']['permissions']);
    }

    /**
     * Nested defer prop is included on partial request.
     *
     * @return void
     */
    public function testNestedDeferPropIsIncludedOnPartialRequest(): void
    {
        $page = $this->makePage($this->makePartialRequest('auth.notifications'), [
            'auth' => [
                'user' => 'Evgeny',
                'notifications' => Inertia::defer(fn(): array => ['new message']),
            ],
        ]);

        $this->assertSame(['new message'], $page['props']['auth']['notifications']);
    }

    /**
     * Nested always prop is included on partial request.
     *
     * @return void
     */
    public function testNestedAlwaysPropIsIncludedOnPartialRequest(): void
    {
        $page = $this->makePage($this->makePartialRequest('auth.user'), [
            'auth' => [
                'user' => 'Evgeny',
                'errors' => Inertia::always(fn(): array => ['name' => 'required']),
            ],
        ]);

        $this->assertSame('Evgeny', $page['props']['auth']['user']);
        $this->assertSame(['name' => 'required'], $page['props']['auth']['errors']);
    }

    /**
     * Top level always prop is included when not requested.
     *
     * @return void
     */
    public function testTopLevelAlwaysPropIsIncludedWhenNotRequested(): void
    {
        $page = $this->makePage($this->makePartialRequest('other'), [
            'other' => 'value',
            'errors' => Inertia::always(fn(): array => ['name' => 'required']),
        ]);

        $this->assertSame('value', $page['props']['other']);
        $this->assertSame(['name' => 'required'], $page['props']['errors']);
    }

    /**
     * Nested merge prop is included on partial request.
     *
     * @return void
     */
    public function testNestedMergePropIsIncludedOnPartialRequest(): void
    {
        $page = $this->makePage($this->makePartialRequest('feed.posts'), [
            'feed' => [
                'posts' => new MergeProp([['id' => 1]]),
            ],
        ]);

        $this->assertSame([['id' => 1]], $page['props']['feed']['posts']);
    }

    /**
     * Nested prop is excluded via except header.
     *
     * @return void
     */
    public function testNestedPropIsExcludedViaExceptHeader(): void
    {
        $request = $this->makeRequest('/', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'TestComponent',
            'X-Inertia-Partial-Data' => 'auth',
            'X-Inertia-Partial-Except' => 'auth.token',
        ]);

        $page = $this->makePage($request, [
            'auth' => [
                'user' => 'Evgeny',
                'token' => 'secret',
            ],
        ]);

        $this->assertSame('Evgeny', $page['props']['auth']['user']);
        $this->assertArrayNotHasKey('token', $page['props']['auth']);
    }

    /**
     * Partial request for parent resolves all nested prop types.
     *
     * @return void
     */
    public function testPartialRequestForParentResolvesAllNestedPropTypes(): void
    {
        $page = $this->makePage($this->makePartialRequest('dashboard'), [
            'dashboard' => [
                'stats' => 'visible',
                'feed' => new MergeProp([['id' => 1]]),
                'notifications' => Inertia::defer(fn(): array => ['msg']),
                'settings' => Inertia::optional(fn(): array => ['theme' => 'dark']),
                'locale' => Inertia::once(fn(): string => 'en'),
            ],
        ]);

        $this->assertSame('visible', $page['props']['dashboard']['stats']);
        $this->assertSame([['id' => 1]], $page['props']['dashboard']['feed']);
        $this->assertSame(['msg'], $page['props']['dashboard']['notifications']);
        $this->assertSame(['theme' => 'dark'], $page['props']['dashboard']['settings']);
        $this->assertSame('en', $page['props']['dashboard']['locale']);
        $this->assertSame(['dashboard.feed'], $page['mergeProps']);
        $this->assertSame(['dashboard.locale' => ['prop' => 'dashboard.locale', 'expiresAt' => null]], $page['onceProps']);
        $this->assertArrayNotHasKey('deferredProps', $page);
    }

    /**
     * Nested defer prop metadata is collected.
     *
     * @return void
     */
    public function testNestedDeferPropMetadataIsCollected(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'auth' => [
                'user' => 'Evgeny',
                'notifications' => Inertia::defer(fn(): array => []),
            ],
        ]);

        $this->assertSame(['default' => ['auth.notifications']], $page['deferredProps']);
    }

    /**
     * Nested defer prop metadata preserves group.
     *
     * @return void
     */
    public function testNestedDeferPropMetadataPreservesGroup(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'auth' => [
                'notifications' => Inertia::defer(fn(): array => [], 'sidebar'),
                'messages' => Inertia::defer(fn(): array => [], 'sidebar'),
            ],
        ]);

        $this->assertSame(['sidebar' => ['auth.notifications', 'auth.messages']], $page['deferredProps']);
    }

    /**
     * Closure returning defer prop metadata is collected.
     *
     * @return void
     */
    public function testClosureReturningDeferPropMetadataIsCollected(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'auth' => fn(): array => [
                'user' => 'Evgeny',
                'notifications' => Inertia::defer(fn(): array => [], 'alerts'),
            ],
        ]);

        $this->assertSame(['alerts' => ['auth.notifications']], $page['deferredProps']);
    }

    /**
     * Nested merge prop metadata is collected.
     *
     * @return void
     */
    public function testNestedMergePropMetadataIsCollected(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'feed' => [
                'posts' => new MergeProp([['id' => 1]]),
            ],
        ]);

        $this->assertSame(['feed.posts'], $page['mergeProps']);
    }

    /**
     * Nested prepend merge prop metadata is collected.
     *
     * @return void
     */
    public function testNestedPrependMergePropMetadataIsCollected(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'feed' => [
                'posts' => (new MergeProp([['id' => 1]]))->prepend(),
            ],
        ]);

        $this->assertSame(['feed.posts'], $page['prependProps']);
    }

    /**
     * Nested deep merge prop metadata is collected.
     *
     * @return void
     */
    public function testNestedDeepMergePropMetadataIsCollected(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'settings' => [
                'preferences' => (new MergeProp(['theme' => 'dark']))->deepMerge(),
            ],
        ]);

        $this->assertSame(['settings.preferences'], $page['deepMergeProps']);
    }

    /**
     * Nested merge prop with nested path metadata is collected.
     *
     * @return void
     */
    public function testNestedMergePropWithNestedPathMetadataIsCollected(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'feed' => [
                'posts' => (new MergeProp(['data' => [['id' => 1]]]))->append('data'),
            ],
        ]);

        $this->assertSame(['feed.posts.data'], $page['mergeProps']);
    }

    /**
     * Nested merge prop with match on metadata is collected.
     *
     * @return void
     */
    public function testNestedMergePropWithMatchOnMetadataIsCollected(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'feed' => [
                'posts' => (new MergeProp([['id' => 1]]))->matchOn('id')->deepMerge(),
            ],
        ]);

        $this->assertSame(['feed.posts'], $page['deepMergeProps']);
        $this->assertSame(['feed.posts.id'], $page['matchPropsOn']);
    }

    /**
     * Nested defer with merge metadata is collected.
     *
     * @return void
     */
    public function testNestedDeferWithMergeMetadataIsCollected(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'feed' => [
                'posts' => Inertia::defer(fn(): array => [['id' => 1]])->merge(),
            ],
        ]);

        $this->assertSame(['default' => ['feed.posts']], $page['deferredProps']);
        $this->assertSame(['feed.posts'], $page['mergeProps']);
    }

    /**
     * Nested merge metadata is collected on exact partial request.
     *
     * @return void
     */
    public function testNestedMergeMetadataIsCollectedOnExactPartialRequest(): void
    {
        $page = $this->makePage($this->makePartialRequest('feed.posts'), [
            'feed' => [
                'posts' => new MergeProp([['id' => 1]]),
            ],
        ]);

        $this->assertSame([['id' => 1]], $page['props']['feed']['posts']);
        $this->assertSame(['feed.posts'], $page['mergeProps']);
    }

    /**
     * Nested merge metadata is collected when parent is requested.
     *
     * @return void
     */
    public function testNestedMergeMetadataIsCollectedWhenParentIsRequested(): void
    {
        $page = $this->makePage($this->makePartialRequest('feed'), [
            'feed' => [
                'posts' => new MergeProp([['id' => 1]]),
            ],
        ]);

        $this->assertSame([['id' => 1]], $page['props']['feed']['posts']);
        $this->assertSame(['feed.posts'], $page['mergeProps']);
    }

    /**
     * Nested merge prop metadata is suppressed by reset header.
     *
     * @return void
     */
    public function testNestedMergePropMetadataIsSuppressedByResetHeader(): void
    {
        $request = $this->makePartialRequest('feed.posts');
        $request = $request->withHeader('X-Inertia-Reset', 'feed.posts');

        $page = $this->makePage($request, [
            'feed' => [
                'posts' => new MergeProp([['id' => 1]]),
            ],
        ]);

        $this->assertSame([['id' => 1]], $page['props']['feed']['posts']);
        $this->assertArrayNotHasKey('mergeProps', $page);
    }

    /**
     * Nested once prop metadata is collected.
     *
     * @return void
     */
    public function testNestedOncePropMetadataIsCollected(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'config' => [
                'locale' => Inertia::once(fn(): string => 'en'),
            ],
        ]);

        $this->assertSame(['config.locale' => ['prop' => 'config.locale', 'expiresAt' => null]], $page['onceProps']);
    }

    /**
     * Nested once prop with custom key metadata is collected.
     *
     * @return void
     */
    public function testNestedOncePropWithCustomKeyMetadataIsCollected(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'config' => [
                'locale' => Inertia::once(fn(): string => 'en')->as('app-locale'),
            ],
        ]);

        $this->assertSame(['app-locale' => ['prop' => 'config.locale', 'expiresAt' => null]], $page['onceProps']);
    }

    /**
     * Nested once prop is excluded when already loaded.
     *
     * @return void
     */
    public function testNestedOncePropIsExcludedWhenAlreadyLoaded(): void
    {
        $request = $this->makeRequest('/', [
            'X-Inertia' => 'true',
            'X-Inertia-Except-Once-Props' => 'config.locale',
        ]);

        $page = $this->makePage($request, [
            'config' => [
                'locale' => Inertia::once(fn(): string => 'en'),
                'timezone' => 'UTC',
            ],
        ]);

        $this->assertSame('UTC', $page['props']['config']['timezone']);
        $this->assertArrayNotHasKey('locale', $page['props']['config']);
        $this->assertSame(['config.locale' => ['prop' => 'config.locale', 'expiresAt' => null]], $page['onceProps']);
    }

    /**
     * Nested once metadata is collected on exact partial request.
     *
     * @return void
     */
    public function testNestedOnceMetadataIsCollectedOnExactPartialRequest(): void
    {
        $page = $this->makePage($this->makePartialRequest('config.locale'), [
            'config' => [
                'locale' => Inertia::once(fn(): string => 'en'),
            ],
        ]);

        $this->assertSame('en', $page['props']['config']['locale']);
        $this->assertSame(['config.locale' => ['prop' => 'config.locale', 'expiresAt' => null]], $page['onceProps']);
    }

    /**
     * Nested once metadata is collected when parent is requested.
     *
     * @return void
     */
    public function testNestedOnceMetadataIsCollectedWhenParentIsRequested(): void
    {
        $page = $this->makePage($this->makePartialRequest('config'), [
            'config' => [
                'locale' => Inertia::once(fn(): string => 'en'),
            ],
        ]);

        $this->assertSame('en', $page['props']['config']['locale']);
        $this->assertSame(['config.locale' => ['prop' => 'config.locale', 'expiresAt' => null]], $page['onceProps']);
    }

    /**
     * Nested scroll prop metadata is collected.
     *
     * @return void
     */
    public function testNestedScrollPropMetadataIsCollected(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'feed' => [
                'posts' => new ScrollProp(
                    ['data' => [['id' => 1]]],
                    'data',
                    $this->makeScrollMetadata(),
                ),
            ],
        ]);

        $this->assertSame([
            'feed.posts' => [
                'pageName' => 'page',
                'previousPage' => null,
                'nextPage' => 2,
                'currentPage' => 1,
                'reset' => false,
            ],
        ], $page['scrollProps']);
    }

    /**
     * Nested deferred scroll prop is excluded from initial load.
     *
     * @return void
     */
    public function testNestedDeferredScrollPropIsExcludedFromInitialLoad(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'feed' => [
                'posts' => (new ScrollProp(
                    ['data' => [['id' => 1]]],
                    'data',
                    $this->makeScrollMetadata(),
                ))->defer(),
            ],
        ]);

        $this->assertArrayNotHasKey('posts', $page['props']['feed'] ?? []);
        $this->assertSame(['default' => ['feed.posts']], $page['deferredProps']);
    }

    /**
     * Nested scroll prop is included on partial request.
     *
     * @return void
     */
    public function testNestedScrollPropIsIncludedOnPartialRequest(): void
    {
        $page = $this->makePage($this->makePartialRequest('feed.posts'), [
            'feed' => [
                'posts' => new ScrollProp(
                    ['data' => [['id' => 1]]],
                    'data',
                    $this->makeScrollMetadata(),
                ),
            ],
        ]);

        $this->assertSame(['data' => [['id' => 1]]], $page['props']['feed']['posts']);
        $this->assertSame([
            'feed.posts' => [
                'pageName' => 'page',
                'previousPage' => null,
                'nextPage' => 2,
                'currentPage' => 1,
                'reset' => false,
            ],
        ], $page['scrollProps']);
    }

    /**
     * Nested scroll prop reset flag is set by reset header.
     *
     * @return void
     */
    public function testNestedScrollPropResetFlagIsSetByResetHeader(): void
    {
        $request = $this->makeRequest('/', ['X-Inertia-Reset' => 'feed.posts']);

        $page = $this->makePage($request, [
            'feed' => [
                'posts' => new ScrollProp(
                    ['data' => [['id' => 1]]],
                    'data',
                    $this->makeScrollMetadata(),
                ),
            ],
        ]);

        $this->assertTrue($page['scrollProps']['feed.posts']['reset']);
    }

    /**
     * Nested defer once prop suppresses deferred metadata when already loaded.
     *
     * @return void
     */
    public function testNestedDeferOncePropSuppressesDeferredMetadataWhenAlreadyLoaded(): void
    {
        $request = $this->makeRequest('/', ['X-Inertia-Except-Once-Props' => 'feed.posts']);

        $page = $this->makePage($request, [
            'feed' => [
                'posts' => Inertia::defer(fn(): array => [])->once(),
            ],
        ]);

        $this->assertArrayNotHasKey('deferredProps', $page);
    }

    /**
     * Nested defer once prop includes deferred metadata on first load.
     *
     * @return void
     */
    public function testNestedDeferOncePropIncludesDeferredMetadataOnFirstLoad(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'feed' => [
                'posts' => Inertia::defer(fn(): array => [])->once(),
            ],
        ]);

        $this->assertSame(['default' => ['feed.posts']], $page['deferredProps']);
        $this->assertSame(['feed.posts' => ['prop' => 'feed.posts', 'expiresAt' => null]], $page['onceProps']);
    }

    /**
     * Nested props on non partial inertia request behave like initial load.
     *
     * @return void
     */
    public function testNestedPropsOnNonPartialInertiaRequestBehaveLikeInitialLoad(): void
    {
        $request = $this->makeRequest('/', ['X-Inertia' => 'true']);

        $page = $this->makePage($request, [
            'dashboard' => [
                'stats' => 'visible',
                'feed' => new MergeProp([['id' => 1]]),
                'notifications' => Inertia::defer(fn(): array => []),
                'settings' => Inertia::optional(fn(): array => []),
            ],
        ]);

        $this->assertSame('visible', $page['props']['dashboard']['stats']);
        $this->assertSame([['id' => 1]], $page['props']['dashboard']['feed']);
        $this->assertArrayNotHasKey('notifications', $page['props']['dashboard']);
        $this->assertArrayNotHasKey('settings', $page['props']['dashboard']);
        $this->assertSame(['dashboard.feed'], $page['mergeProps']);
        $this->assertSame(['default' => ['dashboard.notifications']], $page['deferredProps']);
    }

    /**
     * Except header suppresses nested merge metadata.
     *
     * @return void
     */
    public function testExceptHeaderSuppressesNestedMergeMetadata(): void
    {
        $request = $this->makeRequest('/', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'TestComponent',
            'X-Inertia-Partial-Data' => 'feed.posts,feed.comments',
            'X-Inertia-Partial-Except' => 'feed.posts',
        ]);

        $page = $this->makePage($request, [
            'feed' => [
                'posts' => new MergeProp([['id' => 1]]),
                'comments' => new MergeProp([['id' => 2]]),
            ],
        ]);

        $this->assertArrayNotHasKey('posts', $page['props']['feed']);
        $this->assertSame([['id' => 2]], $page['props']['feed']['comments']);
        $this->assertSame(['feed.comments'], $page['mergeProps']);
    }

    /**
     * Except header for parent suppresses all nested metadata.
     *
     * @return void
     */
    public function testExceptHeaderForParentSuppressesAllNestedMetadata(): void
    {
        $request = $this->makeRequest('/', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'TestComponent',
            'X-Inertia-Partial-Data' => 'feed,other',
            'X-Inertia-Partial-Except' => 'feed',
        ]);

        $page = $this->makePage($request, [
            'feed' => [
                'posts' => new MergeProp([['id' => 1]]),
            ],
            'other' => 'value',
        ]);

        $this->assertArrayNotHasKey('feed', $page['props']);
        $this->assertSame('value', $page['props']['other']);
        $this->assertArrayNotHasKey('mergeProps', $page);
    }

    /**
     * Deeply nested defer prop is excluded with metadata.
     *
     * @return void
     */
    public function testDeeplyNestedDeferPropIsExcludedWithMetadata(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'app' => [
                'auth' => [
                    'notifications' => Inertia::defer(fn(): array => [], 'alerts'),
                ],
            ],
        ]);

        $this->assertArrayNotHasKey('notifications', $page['props']['app']['auth']);
        $this->assertSame(['alerts' => ['app.auth.notifications']], $page['deferredProps']);
    }

    /**
     * Deeply nested merge prop metadata uses full path.
     *
     * @return void
     */
    public function testDeeplyNestedMergePropMetadataUsesFullPath(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'app' => [
                'feed' => [
                    'posts' => new MergeProp([['id' => 1]]),
                ],
            ],
        ]);

        $this->assertSame(['app.feed.posts'], $page['mergeProps']);
    }

    /**
     * Deeply nested optional prop is included on partial request.
     *
     * @return void
     */
    public function testDeeplyNestedOptionalPropIsIncludedOnPartialRequest(): void
    {
        $page = $this->makePage($this->makePartialRequest('app.auth.permissions'), [
            'app' => [
                'auth' => [
                    'permissions' => Inertia::optional(fn(): array => ['admin']),
                ],
            ],
        ]);

        $this->assertSame(['admin'], $page['props']['app']['auth']['permissions']);
    }

    /**
     * Multiple nested prop types are handled together.
     *
     * @return void
     */
    public function testMultipleNestedPropTypesAreHandledTogether(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'dashboard' => [
                'stats' => 'visible',
                'feed' => new MergeProp([['id' => 1]]),
                'notifications' => Inertia::defer(fn(): array => []),
                'settings' => Inertia::optional(fn(): array => []),
                'locale' => Inertia::once(fn(): string => 'en'),
            ],
        ]);

        $this->assertSame('visible', $page['props']['dashboard']['stats']);
        $this->assertSame([['id' => 1]], $page['props']['dashboard']['feed']);
        $this->assertSame('en', $page['props']['dashboard']['locale']);
        $this->assertArrayNotHasKey('notifications', $page['props']['dashboard']);
        $this->assertArrayNotHasKey('settings', $page['props']['dashboard']);
        $this->assertSame(['dashboard.feed'], $page['mergeProps']);
        $this->assertSame(['default' => ['dashboard.notifications']], $page['deferredProps']);
        $this->assertSame(['dashboard.locale' => ['prop' => 'dashboard.locale', 'expiresAt' => null]], $page['onceProps']);
    }

    /**
     * Deferred props at mixed depths collect correct metadata.
     *
     * @return void
     */
    public function testDeferredPropsAtMixedDepthsCollectCorrectMetadata(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'foo' => Inertia::defer(fn(): string => 'bar'),
            'nested' => [
                'a' => 'b',
                'c' => Inertia::defer(fn(): string => 'd'),
            ],
        ]);

        $this->assertSame('b', $page['props']['nested']['a']);
        $this->assertArrayNotHasKey('foo', $page['props']);
        $this->assertArrayNotHasKey('c', $page['props']['nested']);
        $this->assertSame(['default' => ['foo', 'nested.c']], $page['deferredProps']);
    }

    /**
     * Deferred props at mixed depths resolve on partial request.
     *
     * @return void
     */
    public function testDeferredPropsAtMixedDepthsResolveOnPartialRequest(): void
    {
        $page = $this->makePage($this->makePartialRequest('foo,nested.c'), [
            'foo' => Inertia::defer(fn(): string => 'bar'),
            'nested' => [
                'a' => 'b',
                'c' => Inertia::defer(fn(): string => 'd'),
            ],
        ]);

        $this->assertSame('bar', $page['props']['foo']);
        $this->assertSame('d', $page['props']['nested']['c']);
        $this->assertArrayNotHasKey('a', $page['props']['nested']);
        $this->assertArrayNotHasKey('deferredProps', $page);
    }

    /**
     * Dot notation prop merges into existing nested structure.
     *
     * @return void
     */
    public function testDotNotationPropMergesIntoExistingNestedStructure(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'auth' => [
                'user' => [
                    'name' => 'Evgeny Tomenko',
                    'email' => 'evgeny@example.com',
                ],
            ],
            'auth.user.permissions' => fn(): array => ['edit-posts', 'delete-posts'],
        ]);

        $this->assertSame('Evgeny Tomenko', $page['props']['auth']['user']['name']);
        $this->assertSame('evgeny@example.com', $page['props']['auth']['user']['email']);
        $this->assertSame(['edit-posts', 'delete-posts'], $page['props']['auth']['user']['permissions']);
        $this->assertArrayNotHasKey('auth.user.permissions', $page['props']);
    }

    /**
     * Dot notation prop merges when parent is a closure.
     *
     * @return void
     */
    public function testDotNotationPropMergesWhenParentIsAClosure(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'auth' => fn(): array => [
                'user' => [
                    'name' => 'Evgeny Tomenko',
                    'email' => 'evgeny@example.com',
                ],
            ],
            'auth.user.permissions' => fn(): array => ['edit-posts', 'delete-posts'],
        ]);

        $this->assertSame('Evgeny Tomenko', $page['props']['auth']['user']['name']);
        $this->assertSame('evgeny@example.com', $page['props']['auth']['user']['email']);
        $this->assertSame(['edit-posts', 'delete-posts'], $page['props']['auth']['user']['permissions']);
    }

    /**
     * Dot notation optional prop is excluded from initial load.
     *
     * @return void
     */
    public function testDotNotationOptionalPropIsExcludedFromInitialLoad(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'auth' => [
                'user' => [
                    'name' => 'Evgeny Tomenko',
                    'email' => 'evgeny@example.com',
                ],
            ],
            'auth.user.permissions' => Inertia::optional(fn(): array => ['edit-posts', 'delete-posts']),
        ]);

        $this->assertSame('Evgeny Tomenko', $page['props']['auth']['user']['name']);
        $this->assertSame('evgeny@example.com', $page['props']['auth']['user']['email']);
        $this->assertArrayNotHasKey('permissions', $page['props']['auth']['user']);
        $this->assertArrayNotHasKey('auth.user.permissions', $page['props']);
    }

    /**
     * Dot notation optional prop is included on partial request.
     *
     * @return void
     */
    public function testDotNotationOptionalPropIsIncludedOnPartialRequest(): void
    {
        $page = $this->makePage($this->makePartialRequest('auth.user.permissions'), [
            'auth' => [
                'user' => [
                    'name' => 'Evgeny Tomenko',
                    'email' => 'evgeny@example.com',
                ],
            ],
            'auth.user.permissions' => Inertia::optional(fn(): array => ['edit-posts', 'delete-posts']),
        ]);

        $this->assertSame(['edit-posts', 'delete-posts'], $page['props']['auth']['user']['permissions']);
        $this->assertArrayNotHasKey('auth.user.permissions', $page['props']);
    }

    /**
     * Optional props inside indexed arrays are resolved on partial request.
     *
     * @return void
     */
    public function testOptionalPropsInsideIndexedArraysAreResolvedOnPartialRequest(): void
    {
        $page = $this->makePage($this->makePartialRequest('foos'), [
            'foos' => [
                [
                    'name' => 'First',
                    'bar' => Inertia::optional(fn(): string => 'expensive-data-1'),
                ],
                [
                    'name' => 'Second',
                    'bar' => Inertia::optional(fn(): string => 'expensive-data-2'),
                ],
            ],
        ]);

        $this->assertSame('First', $page['props']['foos'][0]['name']);
        $this->assertSame('expensive-data-1', $page['props']['foos'][0]['bar']);
        $this->assertSame('Second', $page['props']['foos'][1]['name']);
        $this->assertSame('expensive-data-2', $page['props']['foos'][1]['bar']);
    }

    /**
     * Optional props inside indexed arrays are excluded from initial load.
     *
     * @return void
     */
    public function testOptionalPropsInsideIndexedArraysAreExcludedFromInitialLoad(): void
    {
        $resolved = false;

        $page = $this->makePage($this->makeRequest(), [
            'foos' => [
                [
                    'name' => 'First',
                    'bar' => Inertia::optional(function () use (&$resolved): string {
                        $resolved = true;

                        return 'expensive-data';
                    }),
                ],
            ],
        ]);

        $this->assertSame('First', $page['props']['foos'][0]['name']);
        $this->assertArrayNotHasKey('bar', $page['props']['foos'][0]);
        $this->assertFalse($resolved);
    }

    /**
     * Deferred props inside closure are excluded from initial load.
     *
     * @return void
     */
    public function testDeferredPropsInsideClosureAreExcludedFromInitialLoad(): void
    {
        $notificationsResolved = false;
        $rolesResolved = false;

        $page = $this->makePage($this->makeRequest(), [
            'auth' => fn(): array => [
                'user' => [
                    'name' => 'Evgeny Tomenko',
                    'email' => 'evgeny@example.com',
                ],
                'notifications' => Inertia::defer(function () use (&$notificationsResolved): array {
                    $notificationsResolved = true;

                    return ['You have a new follower'];
                }),
                'roles' => Inertia::defer(function () use (&$rolesResolved): array {
                    $rolesResolved = true;

                    return ['admin'];
                }),
            ],
        ]);

        $this->assertSame('Evgeny Tomenko', $page['props']['auth']['user']['name']);
        $this->assertArrayNotHasKey('notifications', $page['props']['auth']);
        $this->assertArrayNotHasKey('roles', $page['props']['auth']);
        $this->assertSame(['default' => ['auth.notifications', 'auth.roles']], $page['deferredProps']);
        $this->assertFalse($notificationsResolved);
        $this->assertFalse($rolesResolved);
    }

    /**
     * Deferred props inside closure are resolved on partial request.
     *
     * @return void
     */
    public function testDeferredPropsInsideClosureAreResolvedOnPartialRequest(): void
    {
        $page = $this->makePage($this->makePartialRequest('auth.notifications,auth.roles'), [
            'auth' => fn(): array => [
                'user' => [
                    'name' => 'Evgeny Tomenko',
                    'email' => 'evgeny@example.com',
                ],
                'notifications' => Inertia::defer(fn(): array => ['You have a new follower']),
                'roles' => Inertia::defer(fn(): array => ['admin']),
            ],
        ]);

        $this->assertSame(['You have a new follower'], $page['props']['auth']['notifications']);
        $this->assertSame(['admin'], $page['props']['auth']['roles']);
    }

    /**
     * Arrays matching callable syntax are not invoked.
     *
     * @return void
     */
    public function testArraysMatchingCallableSyntaxAreNotInvoked(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'job' => [
                'name' => 'Import',
                'fields' => ['Context', 'comment'],
            ],
        ]);

        $this->assertSame(['Context', 'comment'], $page['props']['job']['fields']);
    }

    /**
     * Descends into json serializable props.
     *
     * @return void
     */
    public function testItDescendsIntoJsonSerializableProps(): void
    {
        $dto = new class implements JsonSerializable {
            /**
             * Specify data which should be serialized to JSON.
             *
             * @return array<string, mixed>
             */
            public function jsonSerialize(): mixed
            {
                return ['nested' => ['name' => 'John']];
            }
        };

        $page = $this->makePage($this->makeRequest(), ['dto' => $dto]);

        $this->assertSame(['nested' => ['name' => 'John']], $page['props']['dto']);
    }

    /**
     * Prop types nested in json serializable props are resolved.
     *
     * @return void
     */
    public function testPropTypesNestedInJsonSerializablePropsAreResolved(): void
    {
        $props = fn(): array => [
            'dto' => new class implements JsonSerializable {
                /**
                 * Specify data which should be serialized to JSON.
                 *
                 * @return array<string, mixed>
                 */
                public function jsonSerialize(): mixed
                {
                    return ['thing' => Inertia::defer(fn(): string => 'deferred value'), 'plain' => 1];
                }
            },
        ];

        $page = $this->makePage($this->makeRequest(), $props());

        $this->assertSame(['plain' => 1], $page['props']['dto']);
        $this->assertSame(['default' => ['dto.thing']], $page['deferredProps']);

        $request = $this->makeRequest('/', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'TestComponent',
            'X-Inertia-Partial-Data' => 'dto.thing',
        ]);

        $page = $this->makePage($request, $props());

        $this->assertSame('deferred value', $page['props']['dto']['thing']);
    }

    /**
     * Big integers inside plain objects are wrapped when enabled.
     *
     * @return void
     */
    public function testBigIntegersInsidePlainObjectsAreWrappedWhenEnabled(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'object' => (object)['id' => 900719925474099988],
            'dto' => new class implements JsonSerializable {
                /**
                 * Specify data which should be serialized to JSON.
                 *
                 * @return array<string, mixed>
                 */
                public function jsonSerialize(): mixed
                {
                    return ['id' => 900719925474099988];
                }
            },
        ], preserveBigIntegers: true);

        $this->assertSame(['$bigint' => '900719925474099988'], $page['props']['object']->id);
        $this->assertSame(['$bigint' => '900719925474099988'], $page['props']['dto']['id']);
    }

    /**
     * Big integers inside arbitrary objects are wrapped when enabled.
     *
     * @return void
     */
    public function testBigIntegersInsideArbitraryObjectsAreWrappedWhenEnabled(): void
    {
        $money = new class {
            /**
             * Cents amount.
             *
             * @var int
             */
            public int $cents = 900719925474099988;
        };

        $page = $this->makePage($this->makeRequest(), [
            'money' => $money,
            'nested' => ['money' => $money],
            'wrapped' => (object)['money' => $money],
            'collection' => collection(['id' => 900719925474099988]),
        ], preserveBigIntegers: true);

        $marker = ['$bigint' => '900719925474099988'];

        $this->assertSame($marker, $page['props']['money']->cents);
        $this->assertSame($marker, $page['props']['nested']['money']->cents);
        $this->assertSame($marker, $page['props']['wrapped']->money->cents);
        $this->assertSame($marker, $page['props']['collection']['id']);
    }

    /**
     * Self referencing objects do not recurse forever.
     *
     * @return void
     */
    public function testSelfReferencingObjectsDoNotRecurseForever(): void
    {
        $cyclic = new stdClass();
        $cyclic->id = 900719925474099988;
        $cyclic->self = $cyclic;

        $page = $this->makePage($this->makeRequest(), ['cyclic' => $cyclic], preserveBigIntegers: true);

        $this->assertSame(['$bigint' => '900719925474099988'], $page['props']['cyclic']->id);
    }

    /**
     * Object shared by two props is wrapped in both.
     *
     * @return void
     */
    public function testAnObjectSharedByTwoPropsIsWrappedInBoth(): void
    {
        $shared = (object)['id' => 900719925474099988];

        $page = $this->makePage($this->makeRequest(), ['first' => $shared, 'second' => $shared], preserveBigIntegers: true);

        $marker = ['$bigint' => '900719925474099988'];

        $this->assertSame($marker, $page['props']['first']->id);
        $this->assertSame($marker, $page['props']['second']->id);
    }

    /**
     * Internal objects keep the shape json_encode gives them.
     *
     * @return void
     */
    public function testInternalObjectsKeepTheShapeJsonEncodeGivesThem(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'when' => ['at' => new DateTimeImmutable('2020-01-01T00:00:00Z')],
            'extended' => new class ('2020-01-01T00:00:00Z') extends DateTimeImmutable {
            },
            'bag' => new class (['name' => 'John']) extends ArrayObject {
            },
        ], preserveBigIntegers: true);

        $this->assertSame(
            '{"at":{"date":"2020-01-01 00:00:00.000000","timezone_type":2,"timezone":"Z"}}',
            (string)json_encode($page['props']['when']),
        );
        $this->assertSame(
            '{"date":"2020-01-01 00:00:00.000000","timezone_type":2,"timezone":"Z"}',
            (string)json_encode($page['props']['extended']),
        );
        $this->assertSame('{"name":"John"}', (string)json_encode($page['props']['bag']));
    }

    /**
     * Pure enums are left for json_encode to reject.
     *
     * @return void
     */
    public function testPureEnumsAreLeftForJsonEncodeToReject(): void
    {
        $page = $this->makePage($this->makeRequest(), ['status' => UnitEnum::Index], preserveBigIntegers: true);

        $this->assertSame(UnitEnum::Index, $page['props']['status']);
    }

    /**
     * Big integers inside numerically keyed objects are wrapped without changing the shape.
     *
     * @return void
     */
    public function testBigIntegersInsideNumericallyKeyedObjectsAreWrappedWithoutChangingTheShape(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'list' => (object)['0' => 900719925474099988, '1' => -900719925474099988],
            'empty' => new stdClass(),
        ], preserveBigIntegers: true);

        $this->assertInstanceOf(stdClass::class, $page['props']['list']);
        $this->assertSame(
            '{"0":{"$bigint":"900719925474099988"},"1":{"$bigint":"-900719925474099988"}}',
            (string)json_encode($page['props']['list']),
        );
        $this->assertSame('{}', (string)json_encode($page['props']['empty']));
    }

    /**
     * Big integers are wrapped when enabled.
     *
     * @return void
     */
    public function testBigIntegersAreWrappedWhenEnabled(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'safe' => 42,
            'boundary' => 9007199254740991,
            'negativeBoundary' => -9007199254740991,
            'big' => 900719925474099988,
            'negative' => -900719925474099988,
            'nested' => ['deep' => [900719925474099988, 2]],
        ], preserveBigIntegers: true);

        $this->assertSame(42, $page['props']['safe']);
        $this->assertSame(9007199254740991, $page['props']['boundary']);
        $this->assertSame(-9007199254740991, $page['props']['negativeBoundary']);
        $this->assertSame(['$bigint' => '900719925474099988'], $page['props']['big']);
        $this->assertSame(['$bigint' => '-900719925474099988'], $page['props']['negative']);
        $this->assertSame(['$bigint' => '900719925474099988'], $page['props']['nested']['deep'][0]);
        $this->assertSame(2, $page['props']['nested']['deep'][1]);
    }

    /**
     * Big integers are not wrapped when disabled.
     *
     * @return void
     */
    public function testBigIntegersAreNotWrappedWhenDisabled(): void
    {
        $page = $this->makePage($this->makeRequest(), [
            'big' => 900719925474099988,
        ]);

        $this->assertSame(900719925474099988, $page['props']['big']);
    }
}
