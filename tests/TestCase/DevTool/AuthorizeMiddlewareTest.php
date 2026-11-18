<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\DevTool;

use Cake\Core\Configure;
use Cake\Http\Response;
use Crustum\InertiaCakephp\DevTool\Middleware\AuthorizeMiddleware;
use TestApp\Support\CallableHandler;

/**
 * Authorize middleware test.
 */
class AuthorizeMiddlewareTest extends DevToolTestCase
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
        Configure::write('debug', false);
    }

    /**
     * The configured gate replaces the debug default.
     *
     * @return void
     */
    public function testConfiguredGateReplacesDebugDefault(): void
    {
        $response = (new AuthorizeMiddleware(fn($user = null): true => true))->process(
            $this->makeRequest('/_inertia/devtools/entries'),
            new CallableHandler(fn(): Response => new Response()),
        );
        assert($response instanceof Response);

        $this->assertSame(200, $response->getStatusCode());
    }

    /**
     * Authorization still runs when the gate is configured.
     *
     * @return void
     */
    public function testAuthorizationStillRunsWithConfiguredGate(): void
    {
        $response = (new AuthorizeMiddleware(fn($user = null): false => false))->process(
            $this->makeRequest('/_inertia/devtools/entries'),
            new CallableHandler(fn(): Response => new Response()),
        );
        assert($response instanceof Response);

        $this->assertSame(403, $response->getStatusCode());
    }
}
