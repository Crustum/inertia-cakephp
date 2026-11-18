<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\DevTool;

use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Routing\Router;
use Crustum\InertiaCakephp\DevTool\DevTool;
use Crustum\InertiaCakephp\DevTool\DevToolHeader;
use Crustum\InertiaCakephp\DevTool\IncomingEntryBuilder;
use Crustum\InertiaCakephp\DevTool\SourceLocator;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Middleware\InertiaMiddleware;
use Crustum\InertiaCakephp\Support\Header;
use ReflectionClass;
use RuntimeException;
use TestApp\Support\DevToolsChildSharedSourceMiddleware;
use TestApp\Support\DevToolsInvokableController;
use TestApp\Support\DevToolsParentSharedSourceMiddleware;
use TestApp\Support\DevToolsSharedSourceMiddleware;

/**
 * Collector integration test.
 */
class CollectorIntegrationTest extends DevToolTestCase
{
    /**
     * Set up config.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        Configure::write('InertiaCakephp.devtools.enabled', true);
        Configure::write('InertiaCakephp.devtools.except', []);
    }

    /**
     * Assert a source location points at a line containing the given text.
     *
     * @param array{file: string, line: int} $source Source
     * @param string $needle Needle
     * @return void
     */
    private function assertSourceLineContains(array $source, string $needle): void
    {
        $lines = file($source['file']);

        $this->assertIsArray($lines);
        $this->assertArrayHasKey($source['line'] - 1, $lines, "No line {$source['line']} in {$source['file']}");
        $this->assertStringContainsString($needle, $lines[$source['line'] - 1]);
    }

    /**
     * Run a page render through the middleware.
     *
     * @param string $component Component
     * @param array<array-key, mixed> $props Props
     * @param array<string, string> $headers Headers
     * @param \Crustum\InertiaCakephp\Middleware\InertiaMiddleware|null $middleware Middleware
     * @param array<string, mixed> $params Request params
     * @return \Cake\Http\Response
     */
    protected function renderInertiaPage(
        string $component,
        array $props,
        array $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => ''],
        ?InertiaMiddleware $middleware = null,
        array $params = [],
    ): Response {
        $request = $this->makeRequest('/collector-route', 'GET', $headers);

        if ($params !== []) {
            $request = $request->withAttribute('params', $params);
        }

        return $this->runMiddleware($middleware ?? new InertiaMiddleware(), $request, fn(ServerRequest $request): Response => Inertia::getInstance()->toCakeResponse(
            Inertia::getInstance()->render($component, $props),
            $request,
        ));
    }

    /**
     * Decode a JSON response body.
     *
     * @param \Cake\Http\Response $response Response
     * @return mixed
     */
    protected function json(Response $response): mixed
    {
        return json_decode((string)$response->getBody(), true);
    }

    /**
     * Collector payload reaches the recorder and does not leak into page JSON.
     *
     * @return void
     */
    public function testCollectorPayloadReachesRecorderAndDoesNotLeakIntoPageJson(): void
    {
        $response = $this->renderInertiaPage('Users/Index', ['name' => 'Alice'], params: ['_name' => 'users.index']);

        $this->assertSame(200, $response->getStatusCode());

        $json = $this->json($response);
        $this->assertArrayNotHasKey('devtools', $json);
        $this->assertCount(1, $this->recordedEntries());

        $entry = $this->latestRecordedEntry();

        $this->assertSame('Users/Index', $entry['__meta']['component']);
        $this->assertSame('users.index', $entry['route']['name']);
        $this->assertSame('/collector-route', $entry['route']['uri']);
        $this->assertSame('present', $entry['http']['responseBody']['status']);
        $this->assertSame('Users/Index', $entry['http']['responseBody']['value']['component']);
        $this->assertSame('Alice', $entry['http']['responseBody']['value']['props']['name']);
    }

    /**
     * Props are populated with Inertia metadata.
     *
     * @return void
     */
    public function testPropsArePopulatedWithInertiaMetadata(): void
    {
        $this->renderInertiaPage('Users/Index', [
            'name' => 'Alice',
            'tags' => ['a', 'b'],
            'auth' => ['user' => ['id' => 1, 'name' => 'John']],
            'lazy' => Inertia::optional(fn(): string => 'never resolved'),
            'eager' => Inertia::always(fn(): string => 'always there'),
        ]);

        $entry = $this->latestRecordedEntry();
        $props = $entry['props'];

        $this->assertArrayHasKey('name', $props);
        $this->assertArrayNotHasKey('phpType', $props['name']);
        $this->assertFalse($props['name']['shared']);
        $this->assertSame('Alice', $entry['propValues']['name']);

        $this->assertArrayHasKey('tags', $props);
        $this->assertArrayNotHasKey('phpType', $props['tags']);
        $this->assertArrayNotHasKey('count', $props['tags']);
        $this->assertArrayNotHasKey('model', $props['tags']);
        $this->assertSame(['a', 'b'], $entry['propValues']['tags']);
        $this->assertArrayNotHasKey('tags.0', $props);
        $this->assertArrayNotHasKey('tags.1', $props);
        $this->assertArrayNotHasKey('tags.0', $entry['propValues']);
        $this->assertArrayNotHasKey('tags.1', $entry['propValues']);

        $this->assertSame(['user' => ['id' => 1, 'name' => 'John']], $entry['propValues']['auth']);
        $this->assertArrayNotHasKey('auth.user', $entry['propValues']);
        $this->assertArrayNotHasKey('auth.user.id', $entry['propValues']);
        $this->assertArrayNotHasKey('auth.user.name', $entry['propValues']);

        $this->assertArrayHasKey('eager', $props);
        $this->assertSame('always', $props['eager']['inertiaType']);
        $this->assertSame('always there', $entry['propValues']['eager']);

        $this->assertArrayNotHasKey('lazy', $props);
    }

    /**
     * Prop values are redacted.
     *
     * @return void
     */
    public function testPropValuesAreRedacted(): void
    {
        $this->renderInertiaPage('Users/Index', [
            'token' => 'super-secret',
            'auth' => ['user' => ['name' => 'John', 'api_key' => 'xyz']],
        ]);

        $propValues = $this->latestRecordedEntry()['propValues'];

        $this->assertSame('[REDACTED]', $propValues['token']);
        $this->assertSame('John', $propValues['auth']['user']['name']);
        $this->assertSame('[REDACTED]', $propValues['auth']['user']['api_key']);
    }

    /**
     * Merge direction and deep merge are recorded.
     *
     * @return void
     */
    public function testMergeDirectionAndDeepMergeAreRecorded(): void
    {
        $this->renderInertiaPage('Users/Index', [
            'appended' => Inertia::merge(['a']),
            'prepended' => Inertia::merge(['b'])->prepend(),
            'deepAppended' => Inertia::merge(['c' => 1])->deepMerge(),
            'deepPrepended' => Inertia::merge(['d' => 1])->deepMerge()->prepend(),
            'matched' => Inertia::merge([['id' => 1]])->matchOn('id'),
        ]);

        $props = $this->latestRecordedEntry()['props'];

        $this->assertSame('merge', $props['appended']['inertiaType']);
        $this->assertSame('append', $props['appended']['mergeDirection']);
        $this->assertArrayNotHasKey('deepMerge', $props['appended']);

        $this->assertSame('prepend', $props['prepended']['mergeDirection']);
        $this->assertArrayNotHasKey('deepMerge', $props['prepended']);

        $this->assertSame('append', $props['deepAppended']['mergeDirection']);
        $this->assertTrue($props['deepAppended']['deepMerge']);

        $this->assertSame('prepend', $props['deepPrepended']['mergeDirection']);
        $this->assertTrue($props['deepPrepended']['deepMerge']);

        $this->assertSame('append', $props['matched']['mergeDirection']);
        $this->assertTrue($props['matched']['deepMerge']);
    }

    /**
     * Deferred prop reloaded outside a deferred request reads as regular.
     *
     * @return void
     */
    public function testDeferredPropReloadedOutsideDeferredRequestReadsAsRegular(): void
    {
        $headers = [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => '',
            Header::PARTIAL_COMPONENT => 'Users/Index',
            Header::PARTIAL_ONLY => 'lazy',
        ];
        $this->renderInertiaPage('Users/Index', [
            'lazy' => Inertia::defer(fn(): string => 'loaded', 'groupA'),
        ], $headers);

        $lazy = $this->latestRecordedEntry()['props']['lazy'];
        $this->assertNull($lazy['inertiaType']);
        $this->assertArrayNotHasKey('deferGroup', $lazy);

        $headers[DevToolHeader::DEVTOOLS_DEFERRED] = '1';
        $this->renderInertiaPage('Users/Index', [
            'lazy' => Inertia::defer(fn(): string => 'loaded', 'groupA'),
        ], $headers);

        $lazy = $this->latestRecordedEntry()['props']['lazy'];
        $this->assertSame('defer', $lazy['inertiaType']);
        $this->assertSame('groupA', $lazy['deferGroup']);
    }

    /**
     * Rescued deferred prop is flagged.
     *
     * @return void
     */
    public function testRescuedDeferredPropIsFlagged(): void
    {
        $this->renderInertiaPage('Users/Index', [
            'flaky' => Inertia::defer(fn(): never => throw new RuntimeException('boom'), rescue: true)->live(on: 'order.updated', channel: 'orders.1'),
        ], [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => '',
            Header::PARTIAL_COMPONENT => 'Users/Index',
            Header::PARTIAL_ONLY => 'flaky',
            DevToolHeader::DEVTOOLS_DEFERRED => '1',
        ]);

        $entry = $this->latestRecordedEntry();

        $this->assertSame('defer', $entry['props']['flaky']['inertiaType']);
        $this->assertTrue($entry['props']['flaky']['rescued']);
        $this->assertTrue($entry['props']['flaky']['live']);
        $this->assertArrayNotHasKey('flaky', $entry['propValues'] ?? []);
    }

    /**
     * Once props are flagged.
     *
     * @return void
     */
    public function testOncePropsAreFlagged(): void
    {
        $this->renderInertiaPage('Users/Index', [
            'config' => Inertia::once(fn(): string => 'cached'),
            'plain' => 'nothing',
        ]);

        $props = $this->latestRecordedEntry()['props'];

        $this->assertTrue($props['config']['once']);
        $this->assertArrayNotHasKey('once', $props['plain']);
    }

    /**
     * Live props are flagged without losing their wrapper type.
     *
     * @return void
     */
    public function testLivePropsAreFlaggedWithoutLosingWrapperType(): void
    {
        $this->renderInertiaPage('Users/Index', [
            'order' => Inertia::live('shipped', 'order.updated', 'orders.1'),
            'stats' => Inertia::always(fn(): string => 'up')->live('order.updated', 'orders.1'),
            'plain' => 'nothing',
        ]);

        $props = $this->latestRecordedEntry()['props'];

        $this->assertNull($props['order']['inertiaType']);
        $this->assertTrue($props['order']['live']);

        $this->assertSame('always', $props['stats']['inertiaType']);
        $this->assertTrue($props['stats']['live']);

        $this->assertArrayNotHasKey('live', $props['plain']);
    }

    /**
     * Share sources populate when share is called.
     *
     * @return void
     */
    public function testShareSourcesPopulateWhenShareIsCalled(): void
    {
        $this->inertia->share('flash', 'hello');
        $this->renderInertiaPage('Users/Index', ['name' => 'Alice']);

        $entry = $this->latestRecordedEntry();

        $this->assertTrue($entry['props']['flash']['shared']);
        $this->assertArrayHasKey('file', $entry['props']['flash']['shareSource']);
        $this->assertArrayHasKey('line', $entry['props']['flash']['shareSource']);
    }

    /**
     * Middleware share sources resolve each share method key line.
     *
     * @return void
     */
    public function testMiddlewareShareSourcesResolveEachKeyLine(): void
    {
        $this->renderInertiaPage('Users/Index', ['name' => 'Jane'], middleware: new DevToolsSharedSourceMiddleware());

        $entry = $this->latestRecordedEntry();
        $first = $entry['props']['middleware_first_shared']['shareSource'];
        $second = $entry['props']['middleware_second_shared']['shareSource'];
        $file = (string)(new ReflectionClass(DevToolsSharedSourceMiddleware::class))->getFileName();

        $this->assertSame($file, $first['file']);
        $this->assertSourceLineContains($first, "'middleware_first_shared' => 'one'");
        $this->assertSame($file, $second['file']);
        $this->assertSourceLineContains($second, "'middleware_second_shared' => 'two'");
        $this->assertNotSame($first['line'], $second['line']);
    }

    /**
     * Middleware share sources resolve parent share method keys.
     *
     * @return void
     */
    public function testMiddlewareShareSourcesResolveParentKeys(): void
    {
        $this->renderInertiaPage('Users/Index', ['name' => 'Jane'], middleware: new DevToolsChildSharedSourceMiddleware());

        $entry = $this->latestRecordedEntry();
        $parent = $entry['props']['parent_shared']['shareSource'];
        $child = $entry['props']['child_shared']['shareSource'];
        $parentFile = (string)(new ReflectionClass(DevToolsParentSharedSourceMiddleware::class))->getFileName();
        $childFile = (string)(new ReflectionClass(DevToolsChildSharedSourceMiddleware::class))->getFileName();

        $this->assertSame($parentFile, $parent['file']);
        $this->assertSourceLineContains($parent, "'parent_shared' => 'parent'");
        $this->assertSame($childFile, $child['file']);
        $this->assertSourceLineContains($child, "'child_shared' => 'child'");
        $this->assertNotSame($parent['line'], $child['line']);
    }

    /**
     * Share sources resolve each array key line.
     *
     * @return void
     */
    public function testShareSourcesResolveEachArrayKeyLine(): void
    {
        $this->inertia->share([
            'first_shared' => 'one',
            'second_shared' => 'two',
        ]);

        $this->renderInertiaPage('Users/Index', ['name' => 'Jane']);

        $entry = $this->latestRecordedEntry();
        $first = $entry['props']['first_shared']['shareSource'];
        $second = $entry['props']['second_shared']['shareSource'];

        $this->assertSame(__FILE__, $first['file']);
        $this->assertSourceLineContains($first, "'first_shared' => 'one'");
        $this->assertSame(__FILE__, $second['file']);
        $this->assertSourceLineContains($second, "'second_shared' => 'two'");
        $this->assertNotSame($first['line'], $second['line']);
    }

    /**
     * Render source resolves from the route params fallback.
     *
     * @return void
     */
    public function testRenderSourceResolvesFromRouteParams(): void
    {
        // render-source-marker
        $marker = __LINE__ - 1;

        $request = $this->makeRequest('/route-inertia')->withAttribute('params', [
            DevTool::RENDER_SOURCE_KEY => ['file' => __FILE__, 'line' => $marker],
        ]);

        $entry = (new IncomingEntryBuilder(new SourceLocator()))
            ->build($request, new Response(), 'entry-id', null, false);

        $this->assertSame(__FILE__, $entry->renderSource['file']);
        $this->assertSourceLineContains($entry->renderSource, 'render-source-marker');
    }

    /**
     * Render source resolves to the render call site.
     *
     * @return void
     */
    public function testRenderSourceResolvesToTheRenderCallSite(): void
    {
        $this->renderInertiaPage('Users/Index', ['name' => 'Alice']);

        $entry = $this->latestRecordedEntry();

        $this->assertSame(__FILE__, $entry['renderSource']['file']);
        $this->assertSourceLineContains($entry['renderSource'], 'Inertia::getInstance()->render(');
    }

    /**
     * Action source resolves for invokable controllers.
     *
     * @return void
     */
    public function testActionSourceResolvesForInvokableControllers(): void
    {
        $controller = new DevToolsInvokableController();

        $request = $this->makeRequest('/invokable-route', 'GET', ['X-Inertia' => 'true', 'X-Inertia-Version' => '']);
        $request = $request->withAttribute('params', ['uses' => $controller]);
        Router::setRequest($request);

        $response = $this->runMiddleware(new InertiaMiddleware(), $request, fn(ServerRequest $request): Response => $controller($request));

        $this->assertSame(200, $response->getStatusCode());

        $entry = $this->lastSavedEntry();
        $stub = (string)(new ReflectionClass(DevToolsInvokableController::class))->getFileName();

        $this->assertSame($stub, $entry['route']['actionSource']['file']);
        $this->assertSourceLineContains($entry['route']['actionSource'], 'function __invoke');
    }
}
