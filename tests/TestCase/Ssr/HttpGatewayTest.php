<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Ssr;

use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Event\EventManager;
use Cake\Http\Client as HttpClient;
use Cake\Http\Client\Exception\NetworkException;
use Crustum\InertiaCakephp\Event\SsrRenderFailedEvent;
use Crustum\InertiaCakephp\Ssr\HttpGateway;
use Crustum\InertiaCakephp\Ssr\Response;
use Crustum\InertiaCakephp\Ssr\SsrErrorType;
use Crustum\InertiaCakephp\Ssr\SsrException;
use Crustum\InertiaCakephp\Ssr\SsrRenderFailed;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use TestApp\Support\FakeAdapter;

/**
 * HTTP gateway test.
 */
class HttpGatewayTest extends InertiaTestCase
{
    /**
     * Example page object.
     *
     * @var array<string, mixed>
     */
    protected const EXAMPLE_PAGE = ['component' => 'Foo/Bar', 'props' => ['foo' => 'bar'], 'url' => '/test', 'version' => ''];

    /**
     * Gateway under test.
     *
     * @var \Crustum\InertiaCakephp\Ssr\HttpGateway
     */
    protected HttpGateway $gateway;

    /**
     * Fake adapter.
     *
     * @var \TestApp\Support\FakeAdapter
     */
    protected FakeAdapter $adapter;

    /**
     * Captured SSR failure events.
     *
     * @var array<int, \Crustum\InertiaCakephp\Ssr\SsrRenderFailed>
     */
    protected array $events = [];

    /**
     * Set up the gateway with a fake adapter.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->adapter = new FakeAdapter();
        $this->gateway = new HttpGateway();
        $this->gateway->setClient(new HttpClient(['adapter' => $this->adapter]));

        EventManager::instance()->on(
            SsrRenderFailedEvent::NAME,
            function (EventInterface $event): void {
                $subject = $event->getSubject();
                assert($subject instanceof SsrRenderFailed);

                $this->events[] = $subject;
            },
        );
    }

    /**
     * Reset config and listeners.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        EventManager::instance()->off(SsrRenderFailedEvent::NAME);
        Configure::delete('InertiaCakephp.ssr');
        Configure::delete('App.webroot');

        $dir = TMP . 'inertia-hot';

        if (is_file($dir . DS . 'hot')) {
            unlink($dir . DS . 'hot');
            rmdir($dir);
        }

        parent::tearDown();
    }

    /**
     * Configure SSR with a bundle.
     *
     * @param array<string, mixed> $extra Extra config
     * @return void
     */
    protected function withBundle(array $extra = []): void
    {
        Configure::write('InertiaCakephp.ssr.enabled', true);
        Configure::write('InertiaCakephp.ssr.bundle', TESTS . 'TestApp' . DS . 'Support' . DS . 'ssr-bundle.js');

        foreach ($extra as $key => $value) {
            Configure::write('InertiaCakephp.ssr.' . $key, $value);
        }
    }

    /**
     * Fake a JSON response.
     *
     * @param mixed $data Data
     * @param int $status Status
     * @return void
     */
    protected function fakeJson(mixed $data, int $status = 200): void
    {
        $this->adapter->push(FakeAdapter::response((string)json_encode($data), $status));
    }

    /**
     * Create a hot file.
     *
     * @param string $url URL
     * @return void
     */
    protected function createHotFile(string $url = 'http://localhost:5173'): void
    {
        $dir = TMP . 'inertia-hot';
        mkdir($dir, 0777, true);
        file_put_contents($dir . DS . 'hot', $url);
        Configure::write('App.webroot', $dir . DS);
    }

    /**
     * Returns null when SSR is disabled.
     *
     * @return void
     */
    public function testReturnsNullWhenSsrIsDisabled(): void
    {
        Configure::write('InertiaCakephp.ssr.enabled', false);

        $this->assertNull($this->gateway->dispatch(['page' => static::EXAMPLE_PAGE]));
        $this->assertSame([], $this->adapter->sent);
    }

    /**
     * Returns null when no bundle file is detected.
     *
     * @return void
     */
    public function testReturnsNullWhenNoBundleIsDetected(): void
    {
        Configure::write('InertiaCakephp.ssr.enabled', true);
        Configure::write('InertiaCakephp.ssr.bundle');

        $this->assertNull($this->gateway->dispatch(['page' => static::EXAMPLE_PAGE]));
        $this->assertSame([], $this->adapter->sent);
    }

    /**
     * Uses the configured HTTP URL when the bundle file is detected.
     *
     * @return void
     */
    public function testUsesConfiguredHttpUrlWhenBundleIsDetected(): void
    {
        $this->withBundle();
        $this->fakeJson([
            'head' => ['<title>SSR Test</title>', '<style></style>'],
            'body' => '<div id="app">SSR Response</div>',
        ]);

        $response = $this->gateway->dispatch(['page' => static::EXAMPLE_PAGE]);

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame("<title>SSR Test</title>\n<style></style>", $response->head);
        $this->assertSame('<div id="app">SSR Response</div>', $response->body);
        $this->assertSame($this->gateway->getProductionUrl('/render'), (string)$this->adapter->sent[0]->getUri());
    }

    /**
     * Uses the configured HTTP URL when bundle detection is disabled.
     *
     * @return void
     */
    public function testUsesConfiguredHttpUrlWhenBundleDetectionIsDisabled(): void
    {
        $this->withBundle(['ensure_bundle_exists' => false, 'bundle' => null]);
        $this->fakeJson([
            'head' => ['<title>SSR Test</title>', '<style></style>'],
            'body' => '<div id="app">SSR Response</div>',
        ]);

        $response = $this->gateway->dispatch(['page' => static::EXAMPLE_PAGE]);

        $this->assertInstanceOf(Response::class, $response);
    }

    /**
     * Returns null when the HTTP request fails.
     *
     * @return void
     */
    public function testReturnsNullWhenHttpRequestFails(): void
    {
        $this->withBundle();
        $this->fakeJson(null, 500);

        $this->assertNull($this->gateway->dispatch(['page' => static::EXAMPLE_PAGE]));
    }

    /**
     * Returns null when invalid JSON is returned.
     *
     * @return void
     */
    public function testReturnsNullWhenInvalidJsonIsReturned(): void
    {
        $this->withBundle();
        $this->adapter->push(FakeAdapter::response('invalid json'));

        $this->assertNull($this->gateway->dispatch(['page' => static::EXAMPLE_PAGE]));
    }

    /**
     * Health check reports healthy and unhealthy servers.
     *
     * @return void
     */
    public function testHealthCheck(): void
    {
        $this->adapter->push(FakeAdapter::response('', 200));
        $this->assertTrue($this->gateway->isHealthy());

        $this->adapter->push(FakeAdapter::response('', 500));
        $this->assertFalse($this->gateway->isHealthy());

        $refused = new HttpGateway();
        $this->assertFalse($refused->isHealthy());
    }

    /**
     * Uses the hot URL when running hot.
     *
     * @return void
     */
    public function testUsesHotUrlWhenRunningHot(): void
    {
        Configure::write('InertiaCakephp.ssr.enabled', true);
        $this->createHotFile();
        $this->fakeJson([
            'head' => ['<title>Hot SSR</title>'],
            'body' => '<div id="app">Hot Response</div>',
        ]);

        $response = $this->gateway->dispatch(['page' => static::EXAMPLE_PAGE]);

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame('<title>Hot SSR</title>', $response->head);
        $this->assertSame('http://localhost:5173/__inertia_ssr', (string)$this->adapter->sent[0]->getUri());
    }

    /**
     * Uses the hot URL even when the bundle file exists.
     *
     * @return void
     */
    public function testUsesHotUrlEvenWhenBundleExists(): void
    {
        $this->withBundle();
        $this->createHotFile();
        $this->fakeJson([
            'head' => ['<title>Hot SSR</title>'],
            'body' => '<div id="app">Hot Response</div>',
        ]);

        $response = $this->gateway->dispatch(['page' => static::EXAMPLE_PAGE]);

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame('http://localhost:5173/__inertia_ssr', (string)$this->adapter->sent[0]->getUri());
    }

    /**
     * Uses the configured hot URL when running hot.
     *
     * @return void
     */
    public function testUsesConfiguredHotUrlWhenRunningHot(): void
    {
        Configure::write('InertiaCakephp.ssr.enabled', true);
        Configure::write('InertiaCakephp.ssr.hot_url', 'http://custom-hot-server:5173/');
        $this->createHotFile();
        $this->fakeJson([
            'head' => ['<title>Custom Hot SSR</title>'],
            'body' => '<div id="app">Custom Hot Response</div>',
        ]);

        $response = $this->gateway->dispatch(['page' => static::EXAMPLE_PAGE]);

        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame('http://custom-hot-server:5173/__inertia_ssr', (string)$this->adapter->sent[0]->getUri());
    }

    /**
     * Returns null when the path is excluded from SSR.
     *
     * @return void
     */
    public function testReturnsNullWhenPathIsExcluded(): void
    {
        $this->withBundle();
        $this->gateway->except(['admin/*']);

        $request = $this->makeRequest('/admin/dashboard');

        $this->assertNull($this->gateway->dispatch(['page' => static::EXAMPLE_PAGE], $request));
        $this->assertSame([], $this->adapter->sent);
    }

    /**
     * Dispatches when the path is not excluded.
     *
     * @return void
     */
    public function testDispatchesWhenPathIsNotExcluded(): void
    {
        $this->withBundle();
        $this->fakeJson(['head' => ['<title>SSR Test</title>'], 'body' => '<div>SSR</div>']);
        $this->gateway->except(['admin/*']);

        $request = $this->makeRequest('/users');

        $this->assertInstanceOf(Response::class, $this->gateway->dispatch(['page' => static::EXAMPLE_PAGE], $request));
    }

    /**
     * Returns null when the full URL is excluded.
     *
     * @return void
     */
    public function testReturnsNullWhenFullUrlIsExcluded(): void
    {
        $this->withBundle();
        $this->gateway->except(['*/admin/*']);

        $request = $this->makeRequest('/admin/dashboard');

        $this->assertNull($this->gateway->dispatch(['page' => static::EXAMPLE_PAGE], $request));
    }

    /**
     * Except accepts a string.
     *
     * @return void
     */
    public function testExceptAcceptsString(): void
    {
        $this->withBundle();
        $this->gateway->except('admin/*');

        $request = $this->makeRequest('/admin/dashboard');

        $this->assertNull($this->gateway->dispatch(['page' => static::EXAMPLE_PAGE], $request));
    }

    /**
     * Production URL strips the trailing slash.
     *
     * @return void
     */
    public function testProductionUrlStripsTrailingSlash(): void
    {
        Configure::write('InertiaCakephp.ssr.url', 'http://127.0.0.1:13714/');

        $this->assertSame('http://127.0.0.1:13714/render', $this->gateway->getProductionUrl('/render'));
    }

    /**
     * Except can be called multiple times.
     *
     * @return void
     */
    public function testExceptCanBeCalledMultipleTimes(): void
    {
        $this->withBundle();
        $this->gateway->except('admin/*');
        $this->gateway->except(['nova/*', 'filament/*']);

        $request = $this->makeRequest('/nova/resources');

        $this->assertNull($this->gateway->dispatch(['page' => static::EXAMPLE_PAGE], $request));
        $this->assertSame(['admin/*', 'nova/*', 'filament/*'], $this->gateway->getExcludedPaths());
    }

    /**
     * Dispatches an event when SSR fails.
     *
     * @return void
     */
    public function testDispatchesEventWhenSsrFails(): void
    {
        $this->withBundle();
        $this->fakeJson([
            'error' => 'window is not defined',
            'type' => 'browser-api',
            'hint' => 'Wrap in lifecycle hook',
            'browserApi' => 'window',
        ], 500);

        $this->assertNull($this->gateway->dispatch(static::EXAMPLE_PAGE));
        $this->assertCount(1, $this->events);

        $event = $this->events[0];
        $this->assertSame('window is not defined', $event->error);
        $this->assertSame(SsrErrorType::BrowserApi, $event->type);
        $this->assertSame('Wrap in lifecycle hook', $event->hint);
        $this->assertSame('window', $event->browserApi);
        $this->assertSame('Foo/Bar', $event->component());
    }

    /**
     * Handles connection errors gracefully.
     *
     * @return void
     */
    public function testHandlesConnectionErrorsGracefully(): void
    {
        $this->withBundle();
        $this->adapter->push(new NetworkException('Connection refused', $this->makeRequest('/')));

        $this->assertNull($this->gateway->dispatch(static::EXAMPLE_PAGE));
        $this->assertCount(1, $this->events);
        $this->assertSame(SsrErrorType::Connection, $this->events[0]->type);
        $this->assertStringContainsString('Connection refused', $this->events[0]->error);
    }

    /**
     * Throws when throw on error is enabled.
     *
     * @return void
     */
    public function testThrowsWhenThrowOnErrorIsEnabled(): void
    {
        $this->withBundle(['throw_on_error' => true]);
        $this->fakeJson([
            'error' => 'window is not defined',
            'type' => 'browser-api',
            'hint' => 'Wrap in lifecycle hook',
            'browserApi' => 'window',
            'sourceLocation' => 'resources/js/Pages/Dashboard.vue:10:5',
        ], 500);

        $this->expectException(SsrException::class);
        $this->expectExceptionMessage('SSR render failed for component [Foo/Bar]: window is not defined');

        $this->gateway->dispatch(static::EXAMPLE_PAGE);
    }

    /**
     * SSR exceptions contain error details.
     *
     * @return void
     */
    public function testSsrExceptionContainsErrorDetails(): void
    {
        $this->withBundle(['throw_on_error' => true]);
        $this->fakeJson([
            'error' => 'window is not defined',
            'type' => 'browser-api',
            'hint' => 'Wrap in lifecycle hook',
            'browserApi' => 'window',
            'sourceLocation' => 'resources/js/Pages/Dashboard.vue:10:5',
        ], 500);

        try {
            $this->gateway->dispatch(static::EXAMPLE_PAGE);
            $this->fail('Expected SsrException was not thrown');
        } catch (SsrException $ssrException) {
            $this->assertSame('Foo/Bar', $ssrException->component());
            $this->assertSame(SsrErrorType::BrowserApi, $ssrException->type());
            $this->assertSame('Wrap in lifecycle hook', $ssrException->hint());
            $this->assertSame('resources/js/Pages/Dashboard.vue:10:5', $ssrException->sourceLocation());
            $this->assertStringContainsString('at resources/js/Pages/Dashboard.vue:10:5', $ssrException->getMessage());
        }
    }

    /**
     * Throws on connection errors when throw on error is enabled.
     *
     * @return void
     */
    public function testThrowsOnConnectionErrorWhenThrowOnErrorIsEnabled(): void
    {
        $this->withBundle(['throw_on_error' => true]);
        $this->adapter->push(new NetworkException('Connection refused', $this->makeRequest('/')));

        $this->expectException(SsrException::class);
        $this->expectExceptionMessage('Connection refused');

        $this->gateway->dispatch(static::EXAMPLE_PAGE);
    }

    /**
     * Returns null when disabled with a boolean.
     *
     * @return void
     */
    public function testReturnsNullWhenDisabledWithBoolean(): void
    {
        $this->withBundle();
        $this->gateway->disable(true);

        $this->assertNull($this->gateway->dispatch(['page' => static::EXAMPLE_PAGE]));
        $this->assertSame([], $this->adapter->sent);
    }

    /**
     * Returns null when disabled with a closure.
     *
     * @return void
     */
    public function testReturnsNullWhenDisabledWithClosure(): void
    {
        $this->withBundle();
        $this->gateway->disable(fn(): true => true);

        $this->assertNull($this->gateway->dispatch(['page' => static::EXAMPLE_PAGE]));
    }

    /**
     * Disable takes precedence over config.
     *
     * @return void
     */
    public function testDisableTakesPrecedenceOverConfig(): void
    {
        $this->withBundle();
        $this->gateway->disable(false);
        $this->fakeJson(['head' => ['<title>SSR Test</title>'], 'body' => '<div>SSR</div>']);

        $this->assertInstanceOf(Response::class, $this->gateway->dispatch(['page' => static::EXAMPLE_PAGE]));
    }

    /**
     * Does not throw when throw on error is disabled.
     *
     * @return void
     */
    public function testDoesNotThrowWhenThrowOnErrorIsDisabled(): void
    {
        $this->withBundle(['throw_on_error' => false]);
        $this->fakeJson(['error' => 'window is not defined', 'type' => 'browser-api'], 500);

        $this->assertNull($this->gateway->dispatch(static::EXAMPLE_PAGE));
    }

    /**
     * Applies the configured timeout to the SSR request.
     *
     * @return void
     */
    public function testAppliesConfiguredTimeout(): void
    {
        $this->withBundle(['ensure_bundle_exists' => false]);
        Configure::write('InertiaCakephp.ssr.timeout', 5);
        $this->fakeJson(['head' => [], 'body' => '']);

        $this->gateway->dispatch(static::EXAMPLE_PAGE);

        $this->assertSame(5, $this->adapter->optionsSent[0]['timeout']);
    }

    /**
     * Configures the SSR request using the given callback.
     *
     * @return void
     */
    public function testConfiguresRequestUsingCallback(): void
    {
        $this->withBundle(['ensure_bundle_exists' => false]);
        $this->fakeJson(['head' => ['<title>SSR Test</title>'], 'body' => '<div>SSR</div>']);

        $this->gateway->configureRequestUsing(function (array $options): array {
            $options['headers']['X-Tenant'] = 'acme';

            return $options;
        });

        $this->assertInstanceOf(Response::class, $this->gateway->dispatch(static::EXAMPLE_PAGE));
        $this->assertSame('acme', $this->adapter->sent[0]->getHeaderLine('X-Tenant'));
    }

    /**
     * Configures the SSR request when the callback returns nothing.
     *
     * @return void
     */
    public function testConfiguresRequestWhenCallbackReturnsNothing(): void
    {
        $this->withBundle(['ensure_bundle_exists' => false]);
        $this->fakeJson(['head' => ['<title>SSR Test</title>'], 'body' => '<div>SSR</div>']);

        $this->gateway->configureRequestUsing(function (array $options) use (&$seen): void {
            $seen = $options;
        });

        $this->assertInstanceOf(Response::class, $this->gateway->dispatch(static::EXAMPLE_PAGE));
        $this->assertArrayHasKey('headers', $seen);
        $this->assertSame([], $this->adapter->sent[0]->getHeader('X-Tenant'));
    }

    /**
     * Configures the health check request.
     *
     * @return void
     */
    public function testConfiguresHealthCheckRequest(): void
    {
        $this->adapter->push(FakeAdapter::response('', 200));
        $this->gateway->configureRequestUsing(function (array $options): array {
            $options['headers']['X-Tenant'] = 'acme';

            return $options;
        });

        $this->assertTrue($this->gateway->isHealthy());
        $this->assertSame('acme', $this->adapter->sent[0]->getHeaderLine('X-Tenant'));
    }

    /**
     * The request configurator can be reset.
     *
     * @return void
     */
    public function testRequestConfiguratorCanBeReset(): void
    {
        $this->withBundle(['ensure_bundle_exists' => false]);
        $this->fakeJson(['head' => ['<title>SSR Test</title>'], 'body' => '<div>SSR</div>']);

        $this->gateway->configureRequestUsing(function (array $options): array {
            $options['headers']['X-Tenant'] = 'acme';

            return $options;
        });
        $this->gateway->configureRequestUsing();

        $this->assertInstanceOf(Response::class, $this->gateway->dispatch(static::EXAMPLE_PAGE));
        $this->assertSame([], $this->adapter->sent[0]->getHeader('X-Tenant'));
    }
}
