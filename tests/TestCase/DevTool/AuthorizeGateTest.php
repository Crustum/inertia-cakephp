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
 * Authorize gate test.
 */
class AuthorizeGateTest extends DevToolTestCase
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
     * Authorize a request with a gate.
     *
     * @param callable|null $gate Gate
     * @param \Cake\Http\ServerRequest|null $request Request
     * @return \Cake\Http\Response
     */
    protected function authorize(?callable $gate = null, ?ServerRequest $request = null): Response
    {
        $response = (new AuthorizeMiddleware($gate))->process(
            $request ?? $this->makeRequest('/_inertia/devtools/entries'),
            new CallableHandler(fn(): Response => new Response()),
        );
        assert($response instanceof Response);

        return $response;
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
     * A configured gate is authoritative outside the local environment.
     *
     * @return void
     */
    public function testConfiguredGateIsAuthoritativeOutsideLocal(): void
    {
        $response = $this->authorize(fn($user = null): true => true);

        $this->assertSame(200, $response->getStatusCode());
        $this->savedEntryId();
    }

    /**
     * A failing gate denies access.
     *
     * @return void
     */
    public function testFailingGateDeniesAccess(): void
    {
        $response = $this->authorize(fn($user = null): false => false);

        $this->assertSame(403, $response->getStatusCode());
    }

    /**
     * The local environment is allowed even when the gate fails.
     *
     * @return void
     */
    public function testLocalEnvironmentIsAllowedEvenWhenGateFails(): void
    {
        Configure::write('debug', true);

        $response = $this->authorize(fn($user = null): false => false);

        $this->assertSame(200, $response->getStatusCode());
    }

    /**
     * The gate receives the authenticated user.
     *
     * @return void
     */
    public function testGateReceivesTheAuthenticatedUser(): void
    {
        $gate = fn($user = null): bool => $user === 42;

        $denied = $this->authorize($gate);
        $this->assertSame(403, $denied->getStatusCode());

        $request = $this->makeRequest('/_inertia/devtools/entries')->withAttribute('identity', 42);
        $allowed = $this->authorize($gate, $request);
        $this->assertSame(200, $allowed->getStatusCode());
    }

    /**
     * The gate runs with the session started.
     *
     * @return void
     */
    public function testGateRunsWithTheSessionStarted(): void
    {
        $gate = fn($user = null, $request = null): bool => $request?->getSession() !== null;

        $response = $this->authorize($gate);

        $this->assertSame(200, $response->getStatusCode());
    }
}
