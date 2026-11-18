<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\DevTool;

use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Crustum\InertiaCakephp\DevTool\Middleware\PreserveFlashDataMiddleware;
use TestApp\Support\CallableHandler;
use TestApp\Support\ExampleMiddleware;

/**
 * Flash data test.
 */
class FlashDataTest extends DevToolTestCase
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
     * Validation errors survive the entry request racing the redirect.
     *
     * @return void
     */
    public function testValidationErrorsSurviveTheEntryRequest(): void
    {
        $session = new Session();
        $post = $this->makeRequest('/users', 'POST', [], [], $session);
        $this->runMiddleware(new ExampleMiddleware(), $post, function (ServerRequest $request): Response {
            $request->getSession()->write('errors', ['name' => ['The name field is required.']]);

            return (new Response())->withStatus(302)->withLocation('/users/create');
        });

        $this->assertSame(['name' => ['The name field is required.']], $session->read('errors'));

        $entry = $this->makeRequest('/_inertia/devtools/entries', 'GET', [], [], $session);
        (new PreserveFlashDataMiddleware())->process($entry, new CallableHandler(fn(): Response => new Response()));

        $follow = $this->makeRequest('/users/create', 'GET', [], [], $session);
        $seen = null;
        $this->runMiddleware(new ExampleMiddleware(), $follow, function () use (&$seen): void {
            $seen = (array)($this->inertia->getShared('errors')()->name ?? []);
        });

        $this->assertSame(['The name field is required.'], $seen);
        $this->assertSame(['name' => ['The name field is required.']], $session->read('errors'));
    }

    /**
     * Flashed data is still read by the app after the entry request.
     *
     * @return void
     */
    public function testFlashedDataIsStillReadByTheApp(): void
    {
        $session = new Session();
        $session->write('status', 'saved');

        $entry = $this->makeRequest('/_inertia/devtools/entries', 'GET', [], [], $session);
        (new PreserveFlashDataMiddleware())->process($entry, new CallableHandler(fn(): Response => new Response()));

        $this->assertSame('saved', $session->read('status'));

        $app = $this->makeRequest('/app-page', 'GET', [], [], $session);

        $this->assertSame('saved', $app->getSession()->read('status'));
    }
}
