<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase;

use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Cake\Routing\Router;
use Cake\TestSuite\TestCase;
use Crustum\InertiaCakephp\DevTool\DevTool;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Page\PageFactory;
use Crustum\InertiaCakephp\Support\ContainerRegistry;
use Crustum\InertiaCakephp\Support\DeferredCallbacks;

/**
 * Base test case for Inertia protocol tests.
 */
abstract class InertiaTestCase extends TestCase
{
    /**
     * Shared page factory.
     *
     * @var \Crustum\InertiaCakephp\Page\PageFactory
     */
    protected PageFactory $inertia;

    /**
     * Set up the shared factory.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->inertia = new PageFactory();
        Inertia::setInstance($this->inertia);
    }

    /**
     * Reset the shared factory.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Inertia::setInstance(null);
        ContainerRegistry::setInstance(null);
        DeferredCallbacks::flush();
        DevTool::setRecorder(null);
        Router::reload();
        parent::tearDown();
    }

    /**
     * Create a server request.
     *
     * @param string $url URL
     * @param string $method HTTP method
     * @param array<string, string> $headers Headers
     * @param array<string, mixed> $sessionData Session data
     * @return \Cake\Http\ServerRequest
     */
    protected function makeRequest(
        string $url = '/user/123',
        string $method = 'GET',
        array $headers = [],
        array $sessionData = [],
        ?Session $session = null,
    ): ServerRequest {
        $session ??= new Session();
        foreach ($sessionData as $key => $value) {
            $session->write((string)$key, $value);
        }

        $parts = explode('?', $url, 2);
        $request = new ServerRequest([
            'url' => $url,
            'environment' => [
                'REQUEST_METHOD' => $method,
                'QUERY_STRING' => $parts[1] ?? '',
            ],
            'session' => $session,
        ]);

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        Router::setRequest($request);

        return $request;
    }

    /**
     * Render a page and return its array form.
     *
     * @param array<array-key, mixed> $props Props
     * @param array<string, string> $headers Headers
     * @param string $component Component name
     * @param string $url URL
     * @param string $version Asset version
     * @param array<string, mixed> $shared Shared props
     * @return array<string, mixed>
     */
    protected function renderPage(
        array $props,
        array $headers = ['X-Inertia' => 'true'],
        string $component = 'User/Edit',
        string $url = '/user/123',
        string $version = '123',
        array $shared = [],
    ): array {
        $this->inertia->version($version);
        foreach ($shared as $key => $value) {
            $this->inertia->share($key, $value);
        }

        $page = $this->inertia->render($component, $props);

        return $page->toArray($this->makeRequest($url, 'GET', $headers));
    }

    /**
     * Render a page response.
     *
     * @param array<array-key, mixed> $props Props
     * @param array<string, string> $headers Headers
     * @param string $component Component name
     * @param string $url URL
     * @return \Cake\Http\Response
     */
    protected function renderResponse(
        array $props,
        array $headers = ['X-Inertia' => 'true'],
        string $component = 'User/Edit',
        string $url = '/user/123',
    ): Response {
        $page = $this->inertia->render($component, $props);

        return $this->inertia->toCakeResponse($page, $this->makeRequest($url, 'GET', $headers));
    }

    /**
     * Decode a JSON response body.
     *
     * @param \Cake\Http\Response $response Response
     * @return mixed
     */
    protected function decodeResponse(Response $response): mixed
    {
        return json_decode((string)$response->getBody(), true);
    }
}
