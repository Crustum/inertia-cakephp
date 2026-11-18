<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\DevTool;

use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\DevTool\Middleware\AuthorizeMiddleware;
use Crustum\InertiaCakephp\DevTool\Ulid;
use TestApp\Support\CallableHandler;

/**
 * Authorize test.
 */
class AuthorizeTest extends DevToolTestCase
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
        Configure::write('debug', true);
    }

    /**
     * Save an entry and return its id.
     *
     * @return string
     */
    protected function savedEntryId(): string
    {
        $id = Ulid::generate();

        $this->repo->save($id, ['__meta' => ['id' => $id]]);

        return $id;
    }

    /**
     * The local environment is allowed without a gate.
     *
     * @return void
     */
    public function testLocalEnvironmentIsAllowedWithoutGate(): void
    {
        $response = $this->authorize($this->makeRequest('/_inertia/devtools/entries'));

        $this->assertSame(200, $response->getStatusCode());
    }

    /**
     * Other environments are denied without a gate.
     *
     * @return void
     */
    public function testOtherEnvironmentsAreDeniedWithoutGate(): void
    {
        Configure::write('debug', false);

        $response = $this->authorize($this->makeRequest('/_inertia/devtools/entries'));

        $this->assertSame(403, $response->getStatusCode());
    }

    /**
     * Polling the entries endpoint does not become the previous URL.
     *
     * @return void
     */
    public function testPollingDoesNotBecomePreviousUrl(): void
    {
        $session = $this->makeRequest('/_inertia/devtools/entries')->getSession();
        $this->authorize($this->makeRequest('/_inertia/devtools/entries'));

        $this->assertNull($session->read('inertia.previous_url'));
    }

    /**
     * Authorize a request.
     *
     * @param \Cake\Http\ServerRequest $request Request
     * @return \Cake\Http\Response
     */
    protected function authorize(ServerRequest $request): Response
    {
        $response = (new AuthorizeMiddleware())->process($request, new CallableHandler(fn(): Response => new Response()));
        assert($response instanceof Response);

        return $response;
    }
}
