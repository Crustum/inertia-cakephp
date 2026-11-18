<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Middleware;

use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\Middleware\EncryptHistoryMiddleware;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use TestApp\Support\CallableHandler;

/**
 * History test.
 */
class HistoryTest extends InertiaTestCase
{
    /**
     * Render a page response.
     *
     * @param callable|null $setup Setup callback
     * @return \Cake\Http\Response
     */
    protected function pageResponse(?callable $setup = null): Response
    {
        if ($setup !== null) {
            $setup();
        }

        $request = $this->makeRequest('/', 'GET', ['X-Inertia' => 'true']);

        return $this->inertia->toCakeResponse($this->inertia->render('User/Edit'), $request);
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
     * History is not encrypted or cleared by default.
     *
     * @return void
     */
    public function testHistoryIsNotEncryptedOrClearedByDefault(): void
    {
        $page = $this->json($this->pageResponse());

        $this->assertSame('User/Edit', $page['component']);
        $this->assertArrayNotHasKey('encryptHistory', $page);
        $this->assertArrayNotHasKey('clearHistory', $page);
    }

    /**
     * History can be encrypted.
     *
     * @return void
     */
    public function testHistoryCanBeEncrypted(): void
    {
        $page = $this->json($this->pageResponse(function (): void {
            $this->inertia->encryptHistory();
        }));

        $this->assertSame('User/Edit', $page['component']);
        $this->assertTrue($page['encryptHistory']);
    }

    /**
     * History can be encrypted via middleware.
     *
     * @return void
     */
    public function testHistoryCanBeEncryptedViaMiddleware(): void
    {
        $middleware = new EncryptHistoryMiddleware();
        $request = $this->makeRequest('/', 'GET', ['X-Inertia' => 'true']);

        $response = $middleware->process($request, new CallableHandler(fn(ServerRequest $request): Response => $this->inertia->toCakeResponse($this->inertia->render('User/Edit'), $request)));
        assert($response instanceof Response);

        $page = $this->json($response);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertTrue($page['encryptHistory']);
    }

    /**
     * History can be encrypted globally.
     *
     * @return void
     */
    public function testHistoryCanBeEncryptedGlobally(): void
    {
        Configure::write('InertiaCakephp.history.encrypt', true);

        try {
            $page = $this->json($this->pageResponse());

            $this->assertSame('User/Edit', $page['component']);
            $this->assertTrue($page['encryptHistory']);
        } finally {
            Configure::write('InertiaCakephp.history.encrypt', false);
        }
    }

    /**
     * History encryption can be overridden globally.
     *
     * @return void
     */
    public function testHistoryEncryptionCanBeOverriddenGlobally(): void
    {
        Configure::write('InertiaCakephp.history.encrypt', true);

        try {
            $page = $this->json($this->pageResponse(function (): void {
                $this->inertia->encryptHistory(false);
            }));

            $this->assertArrayNotHasKey('encryptHistory', $page);
        } finally {
            Configure::write('InertiaCakephp.history.encrypt', false);
        }
    }

    /**
     * History can be cleared.
     *
     * @return void
     */
    public function testHistoryCanBeCleared(): void
    {
        $page = $this->json($this->pageResponse(function (): void {
            $this->inertia->clearHistory();
        }));

        $this->assertSame('User/Edit', $page['component']);
        $this->assertTrue($page['clearHistory']);
    }

    /**
     * History is cleared on redirect.
     *
     * @return void
     */
    public function testHistoryIsClearedOnRedirect(): void
    {
        $this->inertia->clearHistory();
        $request = $this->makeRequest('/', 'GET', ['X-Inertia' => 'true']);
        $redirect = (new Response())->withStatus(302)->withLocation('/users');

        $page = $this->inertia->render('User/Edit')->toArray($request);

        $this->assertTrue($page['clearHistory']);
        $this->assertSame('/users', $redirect->getHeaderLine('Location'));
    }

    /**
     * Fragment is not preserved by default.
     *
     * @return void
     */
    public function testFragmentIsNotPreservedByDefault(): void
    {
        $page = $this->json($this->pageResponse());

        $this->assertArrayNotHasKey('preserveFragment', $page);
    }

    /**
     * Fragment can be preserved via the factory.
     *
     * @return void
     */
    public function testFragmentCanBePreservedViaFactory(): void
    {
        $page = $this->json($this->pageResponse(function (): void {
            $this->inertia->preserveFragment();
        }));

        $this->assertTrue($page['preserveFragment']);
    }
}
