<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\DevTool;

use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Routing\Exception\MissingRouteException;
use Cake\Routing\Router;
use Crustum\InertiaCakephp\DevTool\DevToolHeader;
use Crustum\InertiaCakephp\InertiaCakephpPlugin;
use Crustum\InertiaCakephp\Middleware\InertiaMiddleware;

/**
 * Middleware devtools disabled test.
 */
class MiddlewareDevToolsDisabledTest extends DevToolTestCase
{
    /**
     * Set up config.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        Configure::write('InertiaCakephp.devtools.enabled', false);
    }

    /**
     * Nothing is recorded when devtools is disabled.
     *
     * @return void
     */
    public function testNothingIsRecordedWhenDisabled(): void
    {
        $request = $this->makeRequest('/devtools-off');
        $response = $this->runMiddleware(new InertiaMiddleware(), $request, function (ServerRequest $request): Response {
            $page = $this->inertia->render('Users/Index', ['name' => 'Alice'])->toArray($request);

            return (new Response())->withStringBody((string)json_encode($page));
        });

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('', $response->getHeaderLine(DevToolHeader::DEVTOOLS_ID));
        $this->assertStringNotContainsString('data-inertia-devtools-id', (string)$response->getBody());
        $this->assertSame([], $this->repo->all());
    }

    /**
     * The entry endpoints are not registered when devtools is disabled.
     *
     * @return void
     */
    public function testEntryEndpointsAreNotRegisteredWhenDisabled(): void
    {
        Router::reload();

        $routes = Router::createRouteBuilder('/');
        (new InertiaCakephpPlugin())->routes($routes);

        $request = new ServerRequest(['url' => '/_inertia/devtools/entries']);

        $this->expectException(MissingRouteException::class);

        Router::parseRequest($request);
    }

    /**
     * The entry endpoints are registered when devtools is enabled.
     *
     * @return void
     */
    public function testEntryEndpointsAreRegisteredWhenEnabled(): void
    {
        Configure::write('InertiaCakephp.devtools.enabled', true);

        Router::reload();

        $routes = Router::createRouteBuilder('/');
        (new InertiaCakephpPlugin())->routes($routes);

        $request = new ServerRequest(['url' => '/_inertia/devtools/entries']);
        $params = Router::parseRequest($request);

        $this->assertSame('DevToolEntries', $params['controller']);
        $this->assertSame('index', $params['action']);
    }
}
