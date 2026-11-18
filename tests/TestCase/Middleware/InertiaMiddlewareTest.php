<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Middleware;

use Cake\Core\Configure;
use Cake\Core\Container;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Cake\Routing\Router;
use Closure;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Middleware\EnsureDeferredCallbacksRun;
use Crustum\InertiaCakephp\Middleware\InertiaMiddleware;
use Crustum\InertiaCakephp\Prop\AlwaysProp;
use Crustum\InertiaCakephp\Ssr\Gateway;
use Crustum\InertiaCakephp\Support\ContainerRegistry;
use Crustum\InertiaCakephp\Support\DeferredCallbacks;
use Crustum\InertiaCakephp\Support\Header;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use LogicException;
use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\ResponseInterface;
use TestApp\Support\CallableHandler;
use TestApp\Support\CountingGateway;
use TestApp\Support\ExampleMiddleware;

/**
 * Inertia middleware test.
 */
class InertiaMiddlewareTest extends InertiaTestCase
{
    /**
     * Run the middleware stack.
     *
     * @param \Crustum\InertiaCakephp\Middleware\InertiaMiddleware $middleware Middleware
     * @param \Cake\Http\ServerRequest $request Request
     * @param callable $handler Handler
     * @return \Cake\Http\Response
     */
    protected function runMiddleware(InertiaMiddleware $middleware, ServerRequest $request, callable $handler): Response
    {
        $response = $middleware->process($request, new CallableHandler($handler));
        assert($response instanceof Response);

        return $response;
    }

    /**
     * Run the middleware with a page handler.
     *
     * @param \Crustum\InertiaCakephp\Middleware\InertiaMiddleware|null $middleware Middleware
     * @param \Cake\Http\ServerRequest|null $request Request
     * @return \Cake\Http\Response
     */
    protected function runPage(?InertiaMiddleware $middleware = null, ?ServerRequest $request = null): Response
    {
        $middleware ??= new ExampleMiddleware();
        $request ??= $this->makeRequest('/', 'GET', ['X-Inertia' => 'true']);

        $inertia = $request->getHeaderLine(Header::INERTIA) !== '';

        return $this->runMiddleware($middleware, $request, function (ServerRequest $request) use ($inertia): Response {
            if (!$inertia) {
                return new Response();
            }

            return $this->inertia->toCakeResponse(
                $this->inertia->render('User/Edit', ['user' => ['name' => 'Evgeny']]),
                $request,
            );
        });
    }

    /**
     * Decode a JSON response body.
     *
     * @param \Cake\Http\Response $response Response
     * @return array<string, mixed>
     */
    protected function json(Response $response): array
    {
        return (array)json_decode((string)$response->getBody(), true);
    }

    /**
     * No response value redirects back for Inertia requests.
     *
     * @return void
     */
    public function testNoResponseValueRedirectsBackForInertiaRequests(): void
    {
        $called = false;
        $request = $this->makeRequest('/', 'PUT', ['X-Inertia' => 'true', 'Referer' => '/foo']);

        $response = $this->runMiddleware(new InertiaMiddleware(), $request, function () use (&$called): Response {
            $called = true;

            return new Response();
        });

        $this->assertTrue($called);
        $this->assertSame(303, $response->getStatusCode());
        $this->assertSame('/foo', $response->getHeaderLine('Location'));
    }

    /**
     * Redirects from query requests are converted to 303.
     *
     * @return void
     */
    public function testRedirectsFromQueryRequestsAreConvertedTo303(): void
    {
        $request = $this->makeRequest('/', 'QUERY', ['X-Inertia' => 'true']);

        $response = $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStatus(302)->withLocation('/foo'));

        $this->assertSame(303, $response->getStatusCode());
        $this->assertSame('/foo', $response->getHeaderLine('Location'));
    }

    /**
     * No response value can be customized by overriding the middleware method.
     *
     * @return void
     */
    public function testNoResponseValueCanBeCustomized(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('An empty Inertia response was returned.');

        $request = $this->makeRequest('/', 'GET', ['X-Inertia' => 'true', 'Referer' => '/foo']);

        $this->runMiddleware(new ExampleMiddleware(), $request, fn(): Response => new Response());
    }

    /**
     * No response means no response for non-Inertia requests.
     *
     * @return void
     */
    public function testNoResponseForNonInertiaRequests(): void
    {
        $called = false;
        $request = $this->makeRequest('/', 'PUT', ['Referer' => '/foo']);

        $response = $this->runMiddleware(new InertiaMiddleware(), $request, function () use (&$called): Response {
            $called = true;

            return new Response();
        });

        $this->assertTrue($called);
        $this->assertSame(200, $response->getStatusCode());
    }

    /**
     * The version is optional.
     *
     * @return void
     */
    public function testTheVersionIsOptional(): void
    {
        $response = $this->runPage();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('User/Edit', $this->json($response)['component']);
    }

    /**
     * The version can be a number.
     *
     * @return void
     */
    public function testTheVersionCanBeANumber(): void
    {
        $response = $this->runPage(
            new ExampleMiddleware(1597347897973),
            $this->makeRequest('/', 'GET', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1597347897973']),
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('User/Edit', $this->json($response)['component']);
    }

    /**
     * A response body of zero is not treated as empty.
     *
     * @return void
     */
    public function testBodyOfZeroIsNotTreatedAsEmpty(): void
    {
        $request = $this->makeRequest('/', 'GET', ['X-Inertia' => 'true', 'Referer' => '/foo']);

        $response = $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStringBody('0'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('0', (string)$response->getBody());
    }

    /**
     * File downloads are not treated as empty.
     *
     * @return void
     */
    public function testFileDownloadsAreNotTreatedAsEmpty(): void
    {
        $request = $this->makeRequest('/', 'GET', ['X-Inertia' => 'true', 'Referer' => '/foo']);

        $response = $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withDownload('example.vue'));

        $this->assertSame(200, $response->getStatusCode());
    }

    /**
     * Version mismatch instructs a reload.
     *
     * @return void
     */
    public function testVersionMismatchInstructsReload(): void
    {
        $request = $this->makeRequest('/', 'GET', ['X-Inertia' => 'true', 'X-Inertia-Version' => '4321']);

        $response = $this->runPage(new ExampleMiddleware('1234'), $request);

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame((string)$request->getUri(), $response->getHeaderLine(Header::LOCATION));
        $this->assertSame('1234', $response->getHeaderLine(Header::VERSION));
        $this->assertSame('', (string)$response->getBody());
    }

    /**
     * The URL can be resolved with a custom resolver.
     *
     * @return void
     */
    public function testUrlCanBeResolvedWithCustomResolver(): void
    {
        $middleware = new class extends InertiaMiddleware {
            /**
             * Define a callback that returns the relative URL.
             *
             * @return \Closure
             */
            public function urlResolver(): Closure
            {
                return fn(ServerRequest $request): string => '/my-custom-url';
            }
        };

        $response = $this->runPage($middleware);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('/my-custom-url', $this->json($response)['url']);
    }

    /**
     * Validation errors are registered as of default.
     *
     * @return void
     */
    public function testValidationErrorsAreRegistered(): void
    {
        $request = $this->makeRequest('/');

        $this->runMiddleware(new ExampleMiddleware(), $request, function (): Response {
            $this->assertInstanceOf(AlwaysProp::class, Inertia::getShared('errors'));

            return new Response();
        });

        $this->assertTrue(true);
    }

    /**
     * Validation errors can be empty.
     *
     * @return void
     */
    public function testValidationErrorsCanBeEmpty(): void
    {
        $request = $this->makeRequest('/');

        $this->runMiddleware(new ExampleMiddleware(), $request, function (): Response {
            $errors = (Inertia::getShared('errors'))();

            $this->assertIsObject($errors);
            $this->assertSame([], get_object_vars($errors));

            return new Response();
        });
    }

    /**
     * Validation errors are mapped to strings by default.
     *
     * @return void
     */
    public function testValidationErrorsAreMappedToLists(): void
    {
        $request = $this->makeRequest('/', 'GET', [], [
            'errors' => [
                'name' => ['The name field is required.'],
                'email' => ['Not a valid email address.', 'Another email error.'],
            ],
        ]);

        $this->runMiddleware(new ExampleMiddleware(), $request, function (): Response {
            $errors = (Inertia::getShared('errors'))();

            $this->assertSame(['The name field is required.'], $errors->name);
            $this->assertSame(['Not a valid email address.', 'Another email error.'], $errors->email);

            return new Response();
        });
    }

    /**
     * Validation errors with named error bags are scoped.
     *
     * @return void
     */
    public function testValidationErrorsWithNamedBagsAreScoped(): void
    {
        $request = $this->makeRequest('/', 'GET', [], [
            'errors' => [
                'example' => [
                    'name' => ['The name field is required.'],
                    'email' => ['Not a valid email address.'],
                ],
            ],
        ]);

        $this->runMiddleware(new ExampleMiddleware(), $request, function (): Response {
            $errors = (Inertia::getShared('errors'))();

            $this->assertSame(['The name field is required.'], $errors->example->name);
            $this->assertSame(['Not a valid email address.'], $errors->example->email);

            return new Response();
        });
    }

    /**
     * Default validation errors can be overwritten.
     *
     * @return void
     */
    public function testDefaultValidationErrorsCanBeOverwritten(): void
    {
        $request = $this->makeRequest('/', 'GET', ['X-Inertia' => 'true'], [
            'errors' => ['example' => ['name' => ['msg']]],
        ]);

        $response = $this->runPage(new ExampleMiddleware(null, ['errors' => 'foo']), $request);

        $this->assertSame('foo', $this->json($response)['props']['errors']);
    }

    /**
     * Validation errors are scoped to the error bag header.
     *
     * @return void
     */
    public function testValidationErrorsAreScopedToErrorBagHeader(): void
    {
        $request = $this->makeRequest('/', 'GET', [Header::ERROR_BAG => 'example'], [
            'errors' => [
                'default' => [
                    'name' => ['The name field is required.'],
                    'email' => ['Not a valid email address.'],
                ],
            ],
        ]);

        $this->runMiddleware(new ExampleMiddleware(), $request, function (): Response {
            $errors = (Inertia::getShared('errors'))();

            $this->assertSame(['The name field is required.'], $errors->example->name);
            $this->assertSame(['Not a valid email address.'], $errors->example->email);

            return new Response();
        });
    }

    /**
     * Middleware can change the root view via a property.
     *
     * @return void
     */
    public function testRootViewViaProperty(): void
    {
        $middleware = new class extends InertiaMiddleware {
            /**
             * The root template.
             *
             * @var string
             */
            protected string $rootView = 'welcome';
        };

        $this->runPage($middleware, $this->makeRequest('/'));

        $this->assertSame('welcome', $this->inertia->getRootView());
    }

    /**
     * Middleware can change the root view by overriding the method.
     *
     * @return void
     */
    public function testRootViewViaMethod(): void
    {
        $middleware = new class extends InertiaMiddleware {
            /**
             * Set the root template.
             *
             * @param \Cake\Http\ServerRequest $request Current request
             * @return string
             */
            public function rootView(ServerRequest $request): string
            {
                return 'welcome';
            }
        };

        $this->runPage($middleware, $this->makeRequest('/'));

        $this->assertSame('welcome', $this->inertia->getRootView());
    }

    /**
     * Version is a hash of the asset URL.
     *
     * @return void
     */
    public function testVersionByAssetUrl(): void
    {
        Configure::write('App.assetUrl', $url = 'https://example.com/assets');

        try {
            $middleware = new InertiaMiddleware();
            $request = $this->makeRequest('/');

            $this->assertSame(hash('xxh128', $url), $middleware->version($request));
        } finally {
            Configure::delete('App.assetUrl');
        }
    }

    /**
     * Version is a hash of the vite manifest.
     *
     * @return void
     */
    public function testVersionByViteManifest(): void
    {
        $dir = TMP . 'inertia-webroot' . DS . 'build';
        mkdir($dir, 0777, true);
        file_put_contents($dir . DS . 'manifest.json', $contents = (string)json_encode(['vite' => true]));
        Configure::write('App.webroot', TMP . 'inertia-webroot');

        try {
            $middleware = new InertiaMiddleware();

            $this->assertSame(hash('xxh128', $contents), $middleware->version($this->makeRequest('/')));
        } finally {
            unlink($dir . DS . 'manifest.json');
            rmdir($dir);
            rmdir(TMP . 'inertia-webroot');
            Configure::delete('App.webroot');
        }
    }

    /**
     * Version is a hash of the mix manifest.
     *
     * @return void
     */
    public function testVersionByMixManifest(): void
    {
        $dir = TMP . 'inertia-webroot';
        mkdir($dir, 0777, true);
        file_put_contents($dir . DS . 'mix-manifest.json', $contents = (string)json_encode(['mix' => true]));
        Configure::write('App.webroot', $dir);

        try {
            $middleware = new InertiaMiddleware();

            $this->assertSame(hash('xxh128', $contents), $middleware->version($this->makeRequest('/')));
        } finally {
            unlink($dir . DS . 'mix-manifest.json');
            rmdir($dir);
            Configure::delete('App.webroot');
        }
    }

    /**
     * Middleware share once.
     *
     * @return void
     */
    public function testMiddlewareShareOnce(): void
    {
        $middleware = new class extends InertiaMiddleware {
            /**
             * Define the props that are shared once.
             *
             * @param \Cake\Http\ServerRequest $request Current request
             * @return array<string, callable|\Crustum\InertiaCakephp\Prop\OnceProp>
             */
            public function shareOnce(ServerRequest $request): array
            {
                return [
                    'permissions' => fn(): array => ['admin' => true],
                    'settings' => Inertia::once(fn(): array => ['theme' => 'dark'])
                        ->as('app-settings')
                        ->until(60),
                ];
            }
        };

        $response = $this->runPage($middleware);
        $page = $this->json($response);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['admin' => true], $page['props']['permissions']);
        $this->assertSame(['theme' => 'dark'], $page['props']['settings']);
        $this->assertSame(['prop' => 'permissions', 'expiresAt' => null], $page['onceProps']['permissions']);
        $this->assertSame('settings', $page['onceProps']['app-settings']['prop']);
        $this->assertNotNull($page['onceProps']['app-settings']['expiresAt']);
    }

    /**
     * Middleware share and share once are merged.
     *
     * @return void
     */
    public function testMiddlewareShareAndShareOnceAreMerged(): void
    {
        $middleware = new class extends InertiaMiddleware {
            /**
             * Define the props that are shared by default.
             *
             * @param \Cake\Http\ServerRequest $request Current request
             * @return array<string, mixed>
             */
            public function share(ServerRequest $request): array
            {
                return array_merge(parent::share($request), [
                    'flash' => fn(): array => ['message' => 'Hello'],
                ]);
            }

            /**
             * Define the props that are shared once.
             *
             * @param \Cake\Http\ServerRequest $request Current request
             * @return array<string, callable|\Crustum\InertiaCakephp\Prop\OnceProp>
             */
            public function shareOnce(ServerRequest $request): array
            {
                return array_merge(parent::shareOnce($request), [
                    'permissions' => fn(): array => ['admin' => true],
                ]);
            }
        };

        $response = $this->runPage($middleware);
        $page = $this->json($response);

        $this->assertSame(['message' => 'Hello'], $page['props']['flash']);
        $this->assertSame(['admin' => true], $page['props']['permissions']);
        $this->assertSame(['prop' => 'permissions', 'expiresAt' => null], $page['onceProps']['permissions']);
    }

    /**
     * CSRF token shared prop comes from the request attribute.
     *
     * Set by `CsrfProtectionMiddleware`; pages read it to send the
     * `X-CSRF-Token` header on mutating visits.
     *
     * @return void
     */
    public function testCsrfTokenSharedPropComesFromRequestAttribute(): void
    {
        $request = $this->makeRequest('/', 'GET', ['X-Inertia' => 'true'])
            ->withAttribute('csrfToken', 'test-token');

        $response = $this->runPage(new ExampleMiddleware(), $request);

        $this->assertSame('test-token', $this->json($response)['props']['csrfToken']);
    }

    /**
     * Validation errors written during the action reach the page.
     *
     * Shares resolve at page build time, after the controller ran.
     *
     * @return void
     */
    public function testValidationErrorsAreResolvedLazily(): void
    {
        $request = $this->makeRequest('/', 'GET', ['X-Inertia' => 'true']);

        $response = $this->runMiddleware(new ExampleMiddleware(), $request, function (ServerRequest $request): Response {
            $request->getSession()->write('errors', ['name' => ['Required']]);

            return $this->inertia->toCakeResponse(
                $this->inertia->render('User/Edit', []),
                $request,
            );
        });

        $this->assertSame(['name' => ['Required']], $this->json($response)['props']['errors']);
    }

    /**
     * Logged out requests share a null auth user.
     *
     * @return void
     */
    public function testAuthSharedPropIsNullWithoutIdentity(): void
    {
        $request = $this->makeRequest('/');

        $this->runMiddleware(new ExampleMiddleware(), $request, function (): Response {
            $auth = (Inertia::getShared('auth'))();

            $this->assertSame(['user' => null], $auth);

            return new Response();
        });

        $this->assertTrue(true);
    }

    /**
     * Identity maps to whitelisted fields only, secrets always stripped.
     *
     * @return void
     */
    public function testAuthSharedPropMapsIdentity(): void
    {
        $identity = new class {
            /**
             * @return int
             */
            public function getIdentifier(): int
            {
                return 7;
            }

            /**
             * @return array<string, mixed>
             */
            public function getOriginalData(): array
            {
                return [
                    'id' => 7,
                    'name' => 'Evgeny',
                    'email' => 'evgeny@example.com',
                    'avatar' => '/img/a.png',
                    'password' => 'secret-hash',
                    'token' => 'abc',
                ];
            }
        };
        $request = $this->makeRequest('/')->withAttribute('identity', $identity);

        $this->runMiddleware(new ExampleMiddleware(), $request, function (): Response {
            $auth = (Inertia::getShared('auth'))();

            $this->assertSame([
                'user' => [
                    'id' => 7,
                    'name' => 'Evgeny',
                    'email' => 'evgeny@example.com',
                    'avatar' => '/img/a.png',
                ],
            ], $auth);

            return new Response();
        });

        $this->assertTrue(true);
    }

    /**
     * Auth field map and hidden list are configurable.
     *
     * @return void
     */
    public function testAuthSharedPropRespectsConfig(): void
    {
        Configure::write('InertiaCakephp.authFields', ['id', 'name', 'role']);
        Configure::write('InertiaCakephp.authHidden', ['name']);

        try {
            $identity = new class {
                /**
                 * @return int
                 */
                public function getIdentifier(): int
                {
                    return 7;
                }

                /**
                 * @return array<string, mixed>
                 */
                public function getOriginalData(): array
                {
                    return ['id' => 7, 'name' => 'Evgeny', 'role' => 'admin'];
                }
            };
            $request = $this->makeRequest('/')->withAttribute('identity', $identity);

            $this->runMiddleware(new ExampleMiddleware(), $request, function (): Response {
                $auth = (Inertia::getShared('auth'))();

                $this->assertSame(['user' => ['id' => 7, 'role' => 'admin']], $auth);

                return new Response();
            });
        } finally {
            Configure::delete('InertiaCakephp.authFields');
            Configure::delete('InertiaCakephp.authHidden');
        }

        $this->assertTrue(true);
    }

    /**
     * Flash data is preserved on non-Inertia redirect.
     *
     * @return void
     */
    public function testFlashDataIsPreservedOnNonInertiaRedirect(): void
    {
        $session = new Session();
        $request = $this->makeRequest('/action', 'GET', [], [], $session);
        $this->inertia->flash('message', 'Success!', $request);

        $response = $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStatus(302)->withLocation('/dashboard'));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(['message' => 'Success!'], $session->read('inertia.flash_data'));

        $dashboard = $this->makeRequest('/dashboard', 'GET', ['X-Inertia' => 'true'], [], $session);
        $page = $this->inertia->render('Dashboard')->toArray($dashboard);

        $this->assertSame(['message' => 'Success!'], $page['flash']);
    }

    /**
     * Redirect with hash fragment returns 409 for Inertia requests.
     *
     * @return void
     */
    public function testFragmentRedirectReturns409(): void
    {
        $request = $this->makeRequest('/action', 'GET', ['X-Inertia' => 'true']);

        $response = $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStatus(302)->withLocation('/article#section'));

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame('/article#section', $response->getHeaderLine(Header::REDIRECT));
        $this->assertSame('', (string)$response->getBody());
    }

    /**
     * Redirect without hash fragment is not intercepted.
     *
     * @return void
     */
    public function testRedirectWithoutFragmentIsNotIntercepted(): void
    {
        $request = $this->makeRequest('/action', 'POST', ['X-Inertia' => 'true']);

        $response = $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStatus(302)->withLocation('/article'));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('/article', $response->getHeaderLine('Location'));
    }

    /**
     * Fragment redirect is not intercepted for non-Inertia requests.
     *
     * @return void
     */
    public function testFragmentRedirectNotInterceptedForNonInertia(): void
    {
        $request = $this->makeRequest('/action', 'GET');

        $response = $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStatus(302)->withLocation('/article#section'));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('/article#section', $response->getHeaderLine('Location'));
    }

    /**
     * Post fragment redirect returns 409.
     *
     * @return void
     */
    public function testPostFragmentRedirectReturns409(): void
    {
        $request = $this->makeRequest('/action', 'POST', ['X-Inertia' => 'true']);

        $response = $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStatus(302)->withLocation('/article#section'));

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame('/article#section', $response->getHeaderLine(Header::REDIRECT));
    }

    /**
     * Fragment redirect is not intercepted for prefetch requests.
     *
     * @return void
     */
    public function testFragmentRedirectNotInterceptedForPrefetch(): void
    {
        $request = $this->makeRequest('/action', 'GET', ['X-Inertia' => 'true', 'Purpose' => 'prefetch']);

        $response = $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStatus(302)->withLocation('/article#section'));

        $this->assertSame(302, $response->getStatusCode());
    }

    /**
     * Deferred callbacks run on fragment redirects.
     *
     * @return void
     */
    public function testDeferredCallbacksRunOnFragmentRedirect(): void
    {
        $called = false;
        $outer = new EnsureDeferredCallbacksRun();
        $inner = new InertiaMiddleware();
        $request = $this->makeRequest('/action', 'POST', ['X-Inertia' => 'true']);

        $response = $outer->process($request, new CallableHandler(function (ServerRequest $request) use ($inner, &$called): ResponseInterface {
            return $inner->process($request, new CallableHandler(function () use (&$called): Response {
                DeferredCallbacks::defer(function () use (&$called): void {
                    $called = true;
                });

                return (new Response())->withStatus(302)->withLocation('/article#section');
            }));
        }));

        DeferredCallbacks::run(true);

        $this->assertSame(409, $response->getStatusCode());
        $this->assertTrue($called);
    }

    /**
     * Deferred callbacks run on location visits.
     *
     * @return void
     */
    public function testDeferredCallbacksRunOnLocationVisit(): void
    {
        $called = false;
        $outer = new EnsureDeferredCallbacksRun();
        $request = $this->makeRequest('/action', 'POST', ['X-Inertia' => 'true']);

        $response = $outer->process($request, new CallableHandler(function () use (&$called): Response {
            DeferredCallbacks::defer(function () use (&$called): void {
                $called = true;
            });

            return Inertia::getInstance()->location('https://example.com', $this->makeRequest('/action', 'POST', ['X-Inertia' => 'true']));
        }));

        DeferredCallbacks::run(true);

        $this->assertSame(409, $response->getStatusCode());
        $this->assertTrue($called);
    }

    /**
     * Deferred callbacks are skipped on failed responses.
     *
     * @return void
     */
    public function testDeferredCallbacksAreSkippedOnFailedResponse(): void
    {
        $called = false;
        $outer = new EnsureDeferredCallbacksRun();
        $request = $this->makeRequest('/action', 'POST', ['X-Inertia' => 'true']);

        $response = $outer->process($request, new CallableHandler(function () use (&$called): MessageInterface {
            DeferredCallbacks::defer(function () use (&$called): void {
                $called = true;
            });

            return (new Response())->withStatus(500)->withHeader(Header::REDIRECT, '/article#section');
        }));

        DeferredCallbacks::run(true);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertFalse($called);
    }

    /**
     * Deferred callbacks are skipped on version mismatch reloads.
     *
     * @return void
     */
    public function testDeferredCallbacksAreSkippedOnVersionMismatch(): void
    {
        $called = false;
        $outer = new EnsureDeferredCallbacksRun();
        $middleware = new ExampleMiddleware('1234');
        $request = $this->makeRequest('/', 'GET', ['X-Inertia' => 'true', 'X-Inertia-Version' => '4321']);

        $response = $outer->process($request, new CallableHandler(function (ServerRequest $request) use ($middleware, &$called): ResponseInterface {
            return $middleware->process($request, new CallableHandler(function () use (&$called): Response {
                DeferredCallbacks::defer(function () use (&$called): void {
                    $called = true;
                });

                return $this->inertia->toCakeResponse(
                    $this->inertia->render('User/Edit'),
                    $this->makeRequest('/', 'GET', ['X-Inertia' => 'true', 'X-Inertia-Version' => '4321']),
                );
            }));
        }));

        DeferredCallbacks::run(true);

        $this->assertSame(409, $response->getStatusCode());
        $this->assertTrue($response->hasHeader(Header::VERSION));
        $this->assertFalse($called);
    }

    /**
     * The vary header is set.
     *
     * @return void
     */
    public function testVaryHeaderIsSet(): void
    {
        $response = $this->runMiddleware(new InertiaMiddleware(), $this->makeRequest('/'), fn(): Response => $this->inertia->render('User/Edit')->toArray($this->makeRequest('/'))
            ? new Response()
            : new Response());

        $this->assertSame('X-Inertia', $response->getHeaderLine('Vary'));
    }

    /**
     * Existing vary header values are preserved.
     *
     * @return void
     */
    public function testExistingVaryHeaderValuesArePreserved(): void
    {
        $response = $this->runMiddleware(new InertiaMiddleware(), $this->makeRequest('/'), fn(): MessageInterface => (new Response())->withHeader('Vary', 'Accept-Language'));

        $this->assertSame('Accept-Language, X-Inertia', $response->getHeaderLine('Vary'));
    }

    /**
     * The vary header is not duplicated.
     *
     * @return void
     */
    public function testVaryHeaderIsNotDuplicated(): void
    {
        $response = $this->runMiddleware(new InertiaMiddleware(), $this->makeRequest('/'), fn(): MessageInterface => (new Response())->withHeader('Vary', 'X-Inertia'));

        $this->assertSame('X-Inertia', $response->getHeaderLine('Vary'));
    }

    /**
     * Empty vary header values are discarded.
     *
     * @return void
     */
    public function testEmptyVaryHeaderValuesAreDiscarded(): void
    {
        $response = $this->runMiddleware(new InertiaMiddleware(), $this->makeRequest('/'), fn(): MessageInterface => (new Response())->withHeader('Vary', ''));

        $this->assertSame('X-Inertia', $response->getHeaderLine('Vary'));
    }

    /**
     * Inertia visits are stored as the previous URL and route.
     *
     * @return void
     */
    public function testVisitsAreStoredAsPreviousLocation(): void
    {
        Configure::write('InertiaCakephp.store_previous_url', true);

        try {
            $session = new Session();
            $initial = $this->makeRequest('/initial', 'GET', [], [], $session);
            $this->runMiddleware(new InertiaMiddleware(), $initial, fn(): Response => new Response());

            $users = $this->makeRequest('/users?filter=active', 'GET', [
                'X-Inertia' => 'true',
                'X-Requested-With' => 'XMLHttpRequest',
            ], [], $session);
            $users = $users->withAttribute('params', ['_name' => 'users.index']);
            Router::setRequest($users);

            $response = $this->runMiddleware(new InertiaMiddleware(), $users, fn(ServerRequest $request): Response => $this->inertia->toCakeResponse(
                $this->inertia->render('Users/Index'),
                $request,
            ));

            $this->assertSame(200, $response->getStatusCode());
            $this->assertSame((string)$users->getUri(), $session->read('inertia.previous_url'));
            $this->assertSame('users.index', $session->read('inertia.previous_route'));
        } finally {
            Configure::write('InertiaCakephp.store_previous_url', false);
        }
    }

    /**
     * Visits are not stored by default.
     *
     * @return void
     */
    public function testVisitsAreNotStoredByDefault(): void
    {
        $session = new Session();
        $initial = $this->makeRequest('/initial', 'GET', [], [], $session);
        $this->runMiddleware(new InertiaMiddleware(), $initial, fn(): Response => new Response());

        $users = $this->makeRequest('/users', 'GET', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'], [], $session);
        $this->runMiddleware(new InertiaMiddleware(), $users, fn(): Response => new Response());

        $this->assertNull($session->read('inertia.previous_url'));
    }

    /**
     * Prefetch visits are not stored.
     *
     * @return void
     */
    public function testPrefetchVisitsAreNotStored(): void
    {
        Configure::write('InertiaCakephp.store_previous_url', true);

        try {
            $session = new Session();
            $users = $this->makeRequest('/users', 'GET', [
                'X-Inertia' => 'true',
                'X-Requested-With' => 'XMLHttpRequest',
                'Purpose' => 'prefetch',
            ], [], $session);
            $this->runMiddleware(new InertiaMiddleware(), $users, fn(): Response => new Response());

            $this->assertNull($session->read('inertia.previous_url'));
        } finally {
            Configure::write('InertiaCakephp.store_previous_url', false);
        }
    }

    /**
     * Non-Inertia Ajax requests are not stored.
     *
     * @return void
     */
    public function testNonInertiaAjaxRequestsAreNotStored(): void
    {
        Configure::write('InertiaCakephp.store_previous_url', true);

        try {
            $session = new Session();
            $users = $this->makeRequest('/users', 'GET', ['X-Requested-With' => 'XMLHttpRequest'], [], $session);
            $this->runMiddleware(new InertiaMiddleware(), $users, fn(): Response => new Response());

            $this->assertNull($session->read('inertia.previous_url'));
        } finally {
            Configure::write('InertiaCakephp.store_previous_url', false);
        }
    }

    /**
     * Non-GET Inertia requests are not stored.
     *
     * @return void
     */
    public function testNonGetRequestsAreNotStored(): void
    {
        Configure::write('InertiaCakephp.store_previous_url', true);

        try {
            $session = new Session();
            $users = $this->makeRequest('/users', 'POST', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'], [], $session);
            $this->runMiddleware(new InertiaMiddleware(), $users, fn(): Response => new Response());

            $this->assertNull($session->read('inertia.previous_url'));
        } finally {
            Configure::write('InertiaCakephp.store_previous_url', false);
        }
    }

    /**
     * Precognitive Inertia requests are not stored.
     *
     * @return void
     */
    public function testPrecognitiveRequestsAreNotStored(): void
    {
        Configure::write('InertiaCakephp.store_previous_url', true);

        try {
            $session = new Session();
            $users = $this->makeRequest('/users', 'GET', [
                'X-Inertia' => 'true',
                'X-Requested-With' => 'XMLHttpRequest',
                'Precognition' => 'true',
            ], [], $session);
            $this->runMiddleware(new InertiaMiddleware(), $users, fn(): Response => new Response());

            $this->assertNull($session->read('inertia.previous_url'));
        } finally {
            Configure::write('InertiaCakephp.store_previous_url', false);
        }
    }

    /**
     * Partial reloads are not stored.
     *
     * @return void
     */
    public function testPartialReloadsAreNotStored(): void
    {
        Configure::write('InertiaCakephp.store_previous_url', true);

        try {
            $session = new Session();
            $users = $this->makeRequest('/users?page=2', 'GET', [
                'X-Inertia' => 'true',
                'X-Requested-With' => 'XMLHttpRequest',
                Header::PARTIAL_COMPONENT => 'Users/Index',
                Header::PARTIAL_ONLY => 'users',
            ], [], $session);
            $response = $this->runMiddleware(new InertiaMiddleware(), $users, fn(ServerRequest $request): Response => $this->inertia->toCakeResponse(
                $this->inertia->render('Users/Index', ['users' => []]),
                $request,
            ));

            $this->assertSame(200, $response->getStatusCode());
            $this->assertNull($session->read('inertia.previous_url'));
        } finally {
            Configure::write('InertiaCakephp.store_previous_url', false);
        }
    }

    /**
     * Partial visits to another component are stored.
     *
     * @return void
     */
    public function testPartialVisitsToAnotherComponentAreStored(): void
    {
        Configure::write('InertiaCakephp.store_previous_url', true);

        try {
            $session = new Session();
            $users = $this->makeRequest('/users', 'GET', [
                'X-Inertia' => 'true',
                'X-Requested-With' => 'XMLHttpRequest',
                Header::PARTIAL_COMPONENT => 'Dashboard',
                Header::PARTIAL_ONLY => 'users',
            ], [], $session);
            $users = $users->withAttribute('params', ['_name' => 'users.index']);
            Router::setRequest($users);

            $response = $this->runMiddleware(new InertiaMiddleware(), $users, fn(ServerRequest $request): Response => $this->inertia->toCakeResponse(
                $this->inertia->render('Users/Index', ['users' => []]),
                $request,
            ));

            $this->assertSame(200, $response->getStatusCode());
            $this->assertSame((string)$users->getUri(), $session->read('inertia.previous_url'));
        } finally {
            Configure::write('InertiaCakephp.store_previous_url', false);
        }
    }

    /**
     * Storing the previous location can be disabled per middleware.
     *
     * @return void
     */
    public function testStoringPreviousLocationCanBeDisabled(): void
    {
        Configure::write('InertiaCakephp.store_previous_url', true);

        try {
            $middleware = new class extends InertiaMiddleware {
                /**
                 * Determine if the visit should be stored.
                 *
                 * @param \Cake\Http\ServerRequest $request Current request
                 * @param \Cake\Http\Response $response Response
                 * @return bool
                 */
                public function shouldStoreCurrentUrl(ServerRequest $request, Response $response): bool
                {
                    return false;
                }
            };

            $session = new Session();
            $users = $this->makeRequest('/users', 'GET', [
                'X-Inertia' => 'true',
                'X-Requested-With' => 'XMLHttpRequest',
            ], [], $session);
            $this->runMiddleware($middleware, $users, fn(): Response => new Response());

            $this->assertNull($session->read('inertia.previous_url'));
        } finally {
            Configure::write('InertiaCakephp.store_previous_url', false);
        }
    }

    /**
     * Middleware registers SSR except paths.
     *
     * @return void
     */
    public function testMiddlewareRegistersSsrExceptPaths(): void
    {
        $gateway = new CountingGateway();
        $container = new Container();
        $container->add(Gateway::class, $gateway);
        ContainerRegistry::setInstance($container);

        $middleware = new class extends InertiaMiddleware {
            /**
             * The paths excluded from SSR.
             *
             * @var array<int, string>
             */
            protected array $withoutSsr = ['admin/*', 'nova/*'];
        };

        $this->runPage($middleware, $this->makeRequest('/admin/dashboard'));

        $this->assertContains('admin/*', $gateway->getExcludedPaths());
        $this->assertContains('nova/*', $gateway->getExcludedPaths());
    }

    /**
     * The request exposes the Inertia detector.
     *
     * @return void
     */
    public function testRequestExposesInertiaDetector(): void
    {
        $request = $this->makeRequest('/', 'GET', ['X-Inertia' => 'true']);
        $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => new Response());

        $this->assertTrue($request->is('inertia'));
    }
}
