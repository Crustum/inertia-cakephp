<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\TestSuite;

use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Closure;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Middleware\InertiaMiddleware;
use Crustum\InertiaCakephp\Support\Header;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use Crustum\InertiaCakephp\TestSuite\AssertableInertia;
use PHPUnit\Framework\AssertionFailedError;
use TestApp\Support\CallableHandler;

/**
 * Assertable Inertia test.
 *
 * Ports the upstream testing scenarios 1:1, with HTTP replaced by a fake
 * reloader that re-renders through the real props resolver.
 */
final class AssertableInertiaTest extends InertiaTestCase
{
    /**
     * Set up page component checks.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        Configure::write('InertiaCakephp.testing.ensure_pages_exist', false);
    }

    /**
     * Build a reloader that re-renders through the real resolver.
     *
     * @param \Closure $render Page renderer receiving the request
     * @return \Closure
     */
    protected function reloader(Closure $render): Closure
    {
        return function (string $url, array $headers) use ($render): array {
            $request = new ServerRequest(['url' => $url]);
            $request = $request->withHeader(Header::INERTIA, 'true');

            foreach ($headers as $name => $value) {
                $request = $request->withHeader($name, $value);
            }

            return $render($request);
        };
    }

    /**
     * The page is recognized as an Inertia response.
     *
     * @return void
     */
    public function testTheViewIsServedByInertia(): void
    {
        $assertable = AssertableInertia::fromResponse(
            $this->renderResponse(['foo' => 'bar'], component: 'foo'),
        );

        $this->assertInstanceOf(AssertableInertia::class, $assertable);
    }

    /**
     * A non-Inertia response fails with a clear message.
     *
     * @return void
     */
    public function testTheViewIsNotServedByInertia(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Not a valid Inertia response.');

        AssertableInertia::fromResponse(new Response());
    }

    /**
     * The component assertion matches.
     *
     * @return void
     */
    public function testTheComponentMatches(): void
    {
        $page = $this->renderPage(['foo' => 'bar'], component: 'foo');

        AssertableInertia::fromPage($page)->component('foo');
    }

    /**
     * A component mismatch fails with a clear message.
     *
     * @return void
     */
    public function testTheComponentDoesNotMatch(): void
    {
        $page = $this->renderPage(['foo' => 'bar'], component: 'foo');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Unexpected Inertia page component.');

        AssertableInertia::fromPage($page)->component('bar');
    }

    /**
     * An existing component file passes the existence check.
     *
     * @return void
     */
    public function testTheComponentExistsOnTheFilesystem(): void
    {
        Configure::write('InertiaCakephp.testing.ensure_pages_exist', true);
        Configure::write('InertiaCakephp.pages.paths', [$this->pagesPath()]);

        $page = $this->renderPage(['foo' => 'bar'], component: 'ExamplePage');

        AssertableInertia::fromPage($page)->component('ExamplePage');
    }

    /**
     * The transformer renames the component before the existence check.
     *
     * @return void
     */
    public function testTheComponentExistsOnTheFilesystemWhenAComponentResolverIsConfigured(): void
    {
        $calledWith = null;

        Inertia::transformComponentUsing(static function (string $name) use (&$calledWith): string {
            $calledWith = $name;

            return "{$name}/Page";
        });

        Configure::write('InertiaCakephp.testing.ensure_pages_exist', true);
        Configure::write('InertiaCakephp.pages.paths', [$this->pagesPath()]);

        $page = $this->renderPage(['foo' => 'bar'], component: 'Example');

        AssertableInertia::fromPage($page)->component('Example/Page');

        $this->assertSame('Example', $calledWith);
    }

    /**
     * A missing component file fails with a clear message.
     *
     * @return void
     */
    public function testTheComponentDoesNotExistOnTheFilesystem(): void
    {
        Configure::write('InertiaCakephp.testing.ensure_pages_exist', true);

        $page = $this->renderPage(['foo' => 'bar'], component: 'foo');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Inertia page component file [foo] does not exist.');

        AssertableInertia::fromPage($page)->component('foo');
    }

    /**
     * The existence check can be force-enabled per assertion.
     *
     * @return void
     */
    public function testItCanForceEnableTheComponentFileExistence(): void
    {
        Configure::write('InertiaCakephp.testing.ensure_pages_exist', false);

        $page = $this->renderPage(['foo' => 'bar'], component: 'foo');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Inertia page component file [foo] does not exist.');

        AssertableInertia::fromPage($page)->component('foo', true);
    }

    /**
     * The existence check can be force-disabled per assertion.
     *
     * @return void
     */
    public function testItCanForceDisableTheComponentFileExistenceCheck(): void
    {
        Configure::write('InertiaCakephp.testing.ensure_pages_exist', true);

        $page = $this->renderPage(['foo' => 'bar'], component: 'foo');

        AssertableInertia::fromPage($page)->component('foo', false);
    }

    /**
     * A component missing relative to the configured paths fails.
     *
     * @return void
     */
    public function testTheComponentDoesNotExistRelativeToAnyOfTheGivenPaths(): void
    {
        Configure::write('InertiaCakephp.testing.ensure_pages_exist', true);
        Configure::write('InertiaCakephp.pages.paths', [TMP . 'missing-pages']);

        $page = $this->renderPage(['foo' => 'bar'], component: 'fixtures/ExamplePage');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage(
            'Inertia page component file [fixtures/ExamplePage] does not exist.',
        );

        AssertableInertia::fromPage($page)->component('fixtures/ExamplePage');
    }

    /**
     * A component without a configured extension fails.
     *
     * @return void
     */
    public function testTheComponentDoesNotExistWithoutOneOfTheConfiguredExtensions(): void
    {
        Configure::write('InertiaCakephp.testing.ensure_pages_exist', true);
        Configure::write('InertiaCakephp.pages.paths', [$this->pagesPath()]);
        Configure::write('InertiaCakephp.pages.extensions', ['bin', 'exe', 'svg']);

        $page = $this->renderPage(['foo' => 'bar'], component: 'fixtures/ExamplePage');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage(
            'Inertia page component file [fixtures/ExamplePage] does not exist.',
        );

        AssertableInertia::fromPage($page)->component('fixtures/ExamplePage');
    }

    /**
     * The page URL assertion matches.
     *
     * @return void
     */
    public function testThePageUrlMatches(): void
    {
        $page = $this->renderPage(['foo' => 'bar'], component: 'foo', url: '/example-url');

        AssertableInertia::fromPage($page)->url('/example-url');
    }

    /**
     * A URL mismatch fails with a clear message.
     *
     * @return void
     */
    public function testThePageUrlDoesNotMatch(): void
    {
        $page = $this->renderPage(['foo' => 'bar'], component: 'foo', url: '/example-url');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Unexpected Inertia page url.');

        AssertableInertia::fromPage($page)->url('/invalid-page');
    }

    /**
     * The asset version assertion matches.
     *
     * @return void
     */
    public function testTheAssetVersionMatches(): void
    {
        $page = $this->renderPage(['foo' => 'bar'], component: 'foo', version: 'example-version');

        AssertableInertia::fromPage($page)->version('example-version');
    }

    /**
     * A version mismatch fails with a clear message.
     *
     * @return void
     */
    public function testTheAssetVersionDoesNotMatch(): void
    {
        $page = $this->renderPage(['foo' => 'bar'], component: 'foo', version: 'example-version');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Unexpected Inertia asset version.');

        AssertableInertia::fromPage($page)->version('different-version');
    }

    /**
     * A reload re-renders and asserts the fresh response.
     *
     * @return void
     */
    public function testReloadingAVisit(): void
    {
        $foo = 0;
        $render = function (ServerRequest $request) use (&$foo): array {
            return $this->inertia->render('foo', ['foo' => $foo++])->toArray($request);
        };

        $assertable = AssertableInertia::fromPage(
            $render($this->makeRequest('/example-url')),
            $this->reloader($render),
        );

        $called = false;

        $assertable->where('foo', 0);
        $assertable->reload(function (AssertableInertia $reloaded) use (&$called): void {
            $reloaded->where('foo', 1);
            $called = true;
        });

        $this->assertTrue($called);
    }

    /**
     * Optional props resolve only on partial reloads.
     *
     * @return void
     */
    public function testOptionalPropsCanBeEvaluated(): void
    {
        $assertable = $this->optionalAssertable();

        $called = false;

        $assertable->where('foo', 'bar');
        $assertable->missing('optional1');
        $assertable->missing('optional2');

        $result = $assertable->reloadOnly('optional1', function (AssertableInertia $reloaded) use (&$called): void {
            $reloaded->missing('foo');
            $reloaded->where('optional1', 'baz');
            $reloaded->missing('optional2');

            $called = true;
        });

        $this->assertSame($assertable, $result);
        $this->assertTrue($called);
    }

    /**
     * Optional props resolve from an except reload using an array.
     *
     * @return void
     */
    public function testOptionalPropsCanBeEvaluatedWithExcept(): void
    {
        $assertable = $this->optionalAssertable();

        $called = false;

        $assertable->reloadOnly(['optional1'], function (AssertableInertia $reloaded) use (&$called): void {
            $reloaded->missing('foo');
            $reloaded->where('optional1', 'baz');
            $reloaded->missing('optional2');

            $called = true;
        });

        $this->assertTrue($called);
    }

    /**
     * Except reloads keep the unlisted props and drop the listed one.
     *
     * @return void
     */
    public function testOptionalPropsCanBeEvaluatedWithExceptReload(): void
    {
        $assertable = $this->optionalAssertable();

        $called = false;

        $assertable->reloadExcept('optional1', function (AssertableInertia $reloaded) use (&$called): void {
            $reloaded->where('foo', 'bar');
            $reloaded->missing('optional1');
            $reloaded->where('optional2', 'qux');

            $called = true;
        });

        $this->assertTrue($called);
    }

    /**
     * Except reloads accept an array of props.
     *
     * @return void
     */
    public function testOptionalPropsCanBeEvaluatedWithExceptArray(): void
    {
        $assertable = $this->optionalAssertable();

        $called = false;

        $assertable->reloadExcept(['optional1'], function (AssertableInertia $reloaded) use (&$called): void {
            $reloaded->where('foo', 'bar');
            $reloaded->missing('optional1');
            $reloaded->where('optional2', 'qux');

            $called = true;
        });

        $this->assertTrue($called);
    }

    /**
     * Deferred props load per group through follow-up reloads.
     *
     * @return void
     */
    public function testAssertAgainstDeferredProps(): void
    {
        $render = (fn(ServerRequest $request): array => $this->inertia->render('foo', [
            'foo' => 'bar',
            'deferred1' => Inertia::defer(fn(): string => 'baz'),
            'deferred2' => Inertia::defer(fn(): string => 'qux', 'custom'),
            'deferred3' => Inertia::defer(fn(): string => 'quux', 'custom'),
        ])->toArray($request));

        $assertable = AssertableInertia::fromPage(
            $render($this->makeRequest('/example-url')),
            $this->reloader($render),
        );

        $called = 0;

        $assertable->where('foo', 'bar');
        $assertable->missing('deferred1');
        $assertable->missing('deferred2');
        $assertable->missing('deferred3');

        $assertable->loadDeferredProps(function (AssertableInertia $reloaded) use (&$called): void {
            $reloaded->where('deferred1', 'baz');
            $reloaded->where('deferred2', 'qux');
            $reloaded->where('deferred3', 'quux');
            $called++;
        });

        $assertable->loadDeferredProps('default', function (AssertableInertia $reloaded) use (&$called): void {
            $reloaded->where('deferred1', 'baz');
            $reloaded->missing('deferred2');
            $reloaded->missing('deferred3');
            $called++;
        });

        $assertable->loadDeferredProps('custom', function (AssertableInertia $reloaded) use (&$called): void {
            $reloaded->missing('deferred1');
            $reloaded->where('deferred2', 'qux');
            $reloaded->where('deferred3', 'quux');
            $called++;
        });

        $assertable->loadDeferredProps(['default', 'custom'], function (AssertableInertia $reloaded) use (&$called): void {
            $reloaded->where('deferred1', 'baz');
            $reloaded->where('deferred2', 'qux');
            $reloaded->where('deferred3', 'quux');
            $called++;
        });

        $this->assertSame(4, $called);
    }

    /**
     * A group named after a global function still resolves.
     *
     * @return void
     */
    public function testDeferredPropsCanBeLoadedFromAGroupNamedAfterAGlobalFunction(): void
    {
        $render = (fn(ServerRequest $request): array => $this->inertia->render('foo', [
            'deferred1' => Inertia::defer(fn(): string => 'baz', 'auth'),
            'deferred2' => Inertia::defer(fn(): string => 'qux', 'custom'),
        ])->toArray($request));

        $assertable = AssertableInertia::fromPage(
            $render($this->makeRequest('/example-url')),
            $this->reloader($render),
        );

        $called = false;

        $assertable->loadDeferredProps('auth', function (AssertableInertia $reloaded) use (&$called): void {
            $reloaded->where('deferred1', 'baz');
            $reloaded->missing('deferred2');

            $called = true;
        });

        $this->assertTrue($called);
    }

    /**
     * Flash data asserts by key, value, and dot notation.
     *
     * @return void
     */
    public function testTheFlashDataCanBeAsserted(): void
    {
        $page = $this->renderPage([], component: 'foo');
        $page['flash'] = [
            'message' => 'Hello World',
            'notification' => ['type' => 'success'],
        ];

        $assertable = AssertableInertia::fromPage($page);

        $assertable->hasFlash('message');
        $assertable->hasFlash('message', 'Hello World');
        $assertable->hasFlash('notification.type', 'success');
        $assertable->missingFlash('other');
        $assertable->missingFlash('notification.other');
    }

    /**
     * Big integers assert as integers when preserving is enabled.
     *
     * @return void
     */
    public function testBigIntegersAreAssertedAsIntegers(): void
    {
        $factory = $this->inertia;
        $page = $factory->render('foo', [
            'order' => ['id' => 900719925474099988, 'lines' => [['reference' => -900719925474099988]]],
        ])->preserveBigIntegers()->flash('id', 900719925474099988);
        $response = $factory->toCakeResponse(
            $page,
            $this->makeRequest('/example-url', 'GET', ['X-Inertia' => 'true']),
        );

        $assertable = AssertableInertia::fromResponse($response);

        $assertable
            ->where('order.id', 900719925474099988)
            ->where('order.lines.0.reference', -900719925474099988)
            ->hasFlash('id', 900719925474099988);

        $this->assertSame(900719925474099988, $assertable->toArray()['props']['order']['id']);
    }

    /**
     * Big integer markers stay untouched without preserving.
     *
     * @return void
     */
    public function testBigIntegerMarkersAreLeftAloneWithoutPreservingBigIntegers(): void
    {
        $page = $this->renderPage(['id' => ['$bigint' => '900719925474099988']], component: 'foo');

        AssertableInertia::fromPage($page)->where('id', ['$bigint' => '900719925474099988']);
    }

    /**
     * A missing flash key fails with a clear message.
     *
     * @return void
     */
    public function testTheFlashAssertionFailsWhenKeyIsMissing(): void
    {
        $page = $this->renderPage(['foo' => 'bar'], component: 'foo');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Inertia Flash Data is missing key [message].');

        AssertableInertia::fromPage($page)->hasFlash('message');
    }

    /**
     * A flash value mismatch fails with a clear message.
     *
     * @return void
     */
    public function testTheFlashAssertionFailsWhenValueDoesNotMatch(): void
    {
        $page = $this->renderPage(['foo' => 'bar'], component: 'foo');
        $page['flash'] = ['message' => 'Hello World'];

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Inertia Flash Data [message] does not match expected value.');

        AssertableInertia::fromPage($page)->hasFlash('message', 'Different');
    }

    /**
     * An existing flash key fails the missing assertion.
     *
     * @return void
     */
    public function testTheMissingFlashAssertionFailsWhenKeyExists(): void
    {
        $page = $this->renderPage(['foo' => 'bar'], component: 'foo');
        $page['flash'] = ['message' => 'Hello World'];

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Inertia Flash Data has unexpected key [message].');

        AssertableInertia::fromPage($page)->missingFlash('message');
    }

    /**
     * A custom failure message is appended to flash assertion failures.
     *
     * @return void
     */
    public function testFlashAssertionAppendsCustomMessage(): void
    {
        $page = $this->renderPage(['foo' => 'bar'], component: 'foo');

        try {
            AssertableInertia::fromPage($page)->hasFlash('message', 'Hello', 'custom context');
            $this->fail('Expected assertion failure.');
        } catch (AssertionFailedError $assertionFailedError) {
            $this->assertStringContainsString('Inertia Flash Data is missing key [message].', $assertionFailedError->getMessage());
            $this->assertStringContainsString('custom context', $assertionFailedError->getMessage());
        }
    }

    /**
     * Scopes fail when a prop was never interacted with.
     *
     * @return void
     */
    public function testScopesFailOnUninteractedProps(): void
    {
        $page = $this->renderPage(['foo' => 'bar', 'baz' => 'qux'], component: 'foo');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Unexpected properties were found on the root level.');

        AssertableInertia::fromPage($page, $this->reloader(fn(ServerRequest $request): array => []))
            ->has('foo')
            ->interacted();
    }

    /**
     * The etc method opts out of the interaction check.
     *
     * @return void
     */
    public function testEtcDisablesTheInteractionCheck(): void
    {
        $page = $this->renderPage(['foo' => 'bar', 'baz' => 'qux'], component: 'foo');

        AssertableInertia::fromPage($page)->has('foo')->etc()->interacted();
    }

    /**
     * Scoped assertions resolve nested props with dot notation.
     *
     * @return void
     */
    public function testScopedAssertions(): void
    {
        $page = $this->renderPage([
            'message' => [
                'subject' => 'Hello',
                'comments' => [
                    ['body' => 'First', 'files' => [['url' => '/a.pdf']]],
                    ['body' => 'Second', 'files' => []],
                ],
            ],
        ], component: 'foo');

        AssertableInertia::fromPage($page)->has('message', function (AssertableInertia $scope): void {
            $scope->has('subject');
            $scope->where('subject', 'Hello');
            $scope->has('comments', 2, function (AssertableInertia $comment): void {
                $comment->has('body');
                $comment->has('files');
            });
        });
    }

    /**
     * Closure expectations receive the actual value.
     *
     * @return void
     */
    public function testWhereAcceptsAClosure(): void
    {
        $page = $this->renderPage(['count' => 5], component: 'foo');

        AssertableInertia::fromPage($page)->where('count', fn(mixed $actual): bool => $actual > 1);
    }

    /**
     * Flash data renders from the session and is consumed.
     *
     * @return void
     */
    public function testFlashDataIsConsumedWhenRendering(): void
    {
        $request = $this->makeRequest(
            '/dashboard',
            'GET',
            ['X-Inertia' => 'true'],
            ['inertia.flash_data' => ['message' => 'Success!']],
        );

        $page = $this->inertia->render('Dashboard', [])->toArray($request);

        AssertableInertia::fromPage($page)->hasFlash('message', 'Success!');

        $fresh = $this->inertia->render('Dashboard', [])->toArray(
            $this->makeRequest('/dashboard', 'GET', ['X-Inertia' => 'true']),
        );

        AssertableInertia::fromPage($fresh)->missingFlash('message');
    }

    /**
     * Flash data survives two consecutive redirects through the middleware.
     *
     * @return void
     */
    public function testFlashDataSurvivesDoubleRedirect(): void
    {
        $session = new Session();
        $session->write('inertia.flash_data', ['message' => 'Success!']);

        $middleware = new InertiaMiddleware();
        $handler = static fn(ServerRequest $request): Response => (new Response())
            ->withStatus(302)
            ->withLocation('/dashboard');

        $this->runMiddleware($middleware, $this->actionRequest($session), $handler);
        $this->runMiddleware($middleware, $this->actionRequest($session), $handler);

        $this->assertSame(['message' => 'Success!'], $session->read('inertia.flash_data'));

        $page = $this->inertia->render('Dashboard', [])->toArray(
            $this->makeRequest('/dashboard', 'GET', ['X-Inertia' => 'true'], [], $session),
        );

        AssertableInertia::fromPage($page)->hasFlash('message', 'Success!');
    }

    /**
     * Build an action request sharing the given session.
     *
     * @param \Cake\Http\Session $session Shared session
     * @return \Cake\Http\ServerRequest
     */
    protected function actionRequest(Session $session): ServerRequest
    {
        return $this->makeRequest('/action', 'GET', ['X-Inertia' => 'true'], [], $session);
    }

    /**
     * Run the middleware stack.
     *
     * @param \Crustum\InertiaCakephp\Middleware\InertiaMiddleware $middleware Middleware
     * @param \Cake\Http\ServerRequest $request Request
     * @param callable $handler Handler
     * @return \Cake\Http\Response
     */
    protected function runMiddleware(
        InertiaMiddleware $middleware,
        ServerRequest $request,
        callable $handler,
    ): Response {
        $response = $middleware->process($request, new CallableHandler($handler));
        assert($response instanceof Response);

        return $response;
    }

    /**
     * Build an assertable page with optional props and a reloader.
     *
     * @return \Crustum\InertiaCakephp\TestSuite\AssertableInertia
     */
    protected function optionalAssertable(): AssertableInertia
    {
        $render = (fn(ServerRequest $request): array => $this->inertia->render('foo', [
            'foo' => 'bar',
            'optional1' => Inertia::optional(fn(): string => 'baz'),
            'optional2' => Inertia::optional(fn(): string => 'qux'),
        ])->toArray($request));

        $assertable = AssertableInertia::fromPage(
            $render($this->makeRequest('/example-url')),
            $this->reloader($render),
        );

        $assertable->where('foo', 'bar');
        $assertable->missing('optional1');
        $assertable->missing('optional2');

        return $assertable;
    }

    /**
     * Get the fixture pages path.
     *
     * @return string
     */
    protected function pagesPath(): string
    {
        return ROOT . DS . 'tests' . DS . 'TestApp' . DS . 'Pages';
    }
}
