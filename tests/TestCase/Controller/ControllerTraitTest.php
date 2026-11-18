<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Controller;

use Cake\Event\Event;
use Cake\Form\FormProtector;
use Cake\Http\Response;
use Cake\Utility\Security;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use Crustum\InertiaCakephp\View\InertiaView;
use TestApp\Support\TraitController;

/**
 * Controller trait test.
 */
class ControllerTraitTest extends InertiaTestCase
{
    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();

        Security::setSalt('inertia-cakephp-test-salt-0123456789abcdef0123456789');
    }

    /**
     * Create a controller for the request.
     *
     * @param string $url URL
     * @param array<string, string> $headers Headers
     * @return \TestApp\Support\TraitController
     */
    protected function makeController(string $url = '/', array $headers = []): TraitController
    {
        $request = $this->makeRequest($url, 'GET', $headers);

        return new TraitController($request, 'Trait');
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
     * No component returns the shared factory.
     *
     * @return void
     */
    public function testNoComponentReturnsSharedFactory(): void
    {
        $controller = $this->makeController();

        $this->assertSame($this->inertia, $controller->inertia());
    }

    /**
     * The factory instance matches the locator.
     *
     * @return void
     */
    public function testFactoryMatchesLocator(): void
    {
        $controller = $this->makeController();
        $factory = $controller->inertia();

        $factory->share('key', 'value');

        $this->assertSame('value', $controller->inertia()->getShared('key'));
    }

    /**
     * Inertia requests defer the explicit page to rendering.
     *
     * The component and props are stored as view vars and the page is
     * built by convention in `render()`, so `Controller.beforeRender`
     * listeners (shared props) run before the page is serialized.
     *
     * @return void
     */
    public function testInertiaRequestsDeferExplicitPageToRender(): void
    {
        $controller = $this->makeController('/users', ['X-Inertia' => 'true']);

        $this->assertNull($controller->inertia('User/Edit', ['user' => ['name' => 'Evgeny']]));

        $vars = $controller->viewBuilder()->getVars();
        $this->assertSame('User/Edit', $vars['component']);
        $this->assertSame(['name' => 'Evgeny'], $vars['user']);

        $response = $controller->render();

        $this->assertSame(200, $response->getStatusCode());
        $page = $this->json($response);
        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame(['name' => 'Evgeny'], $page['props']['user']);
    }

    /**
     * Explicit pages for Inertia visits include beforeRender shares.
     *
     * Shares registered while rendering (after the action) must reach
     * the JSON: the action no longer serializes the page itself.
     *
     * @return void
     */
    public function testExplicitPageIncludesBeforeRenderShares(): void
    {
        $controller = $this->makeController('/users', ['X-Inertia' => 'true']);
        $controller->inertia('User/Edit', ['user' => ['name' => 'Evgeny']]);
        $controller->getEventManager()->on(
            'Controller.beforeRender',
            function (): void {
                Inertia::getInstance()->share('navigation', ['front' => []]);
            },
        );

        $page = $this->json($controller->render());

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame(['front' => []], $page['props']['navigation']);
    }

    /**
     * Initial visits prepare the view layer without replacing the view class.
     *
     * The page itself is built at render time: the action stores only the
     * component, props, and mount template, so `Controller.beforeRender`
     * listeners (shared props) run before serialization.
     *
     * @return void
     */
    public function testInitialVisitsPrepareTheViewLayer(): void
    {
        $controller = $this->makeController('/users');

        $this->assertNull($controller->inertia('User/Edit', ['user' => ['name' => 'Evgeny']]));
        $this->assertNotSame(InertiaView::class, $controller->viewBuilder()->getClassName());

        $vars = $controller->viewBuilder()->getVars();
        $this->assertSame('User/Edit', $vars['component']);
        $this->assertSame(['name' => 'Evgeny'], $vars['user']);
        $this->assertArrayNotHasKey('page', $vars);
        $this->assertSame('Inertia', $controller->viewBuilder()->getTemplatePath());
    }

    /**
     * Inertia location returns a location response.
     *
     * @return void
     */
    public function testInertiaLocationReturnsLocationResponse(): void
    {
        $controller = $this->makeController('/users', ['X-Inertia' => 'true']);
        $response = $controller->inertiaLocation('/foo');

        $this->assertSame(409, $response->getStatusCode());
    }

    /**
     * Generated tokens validate against the same URL and session.
     *
     * @return void
     */
    public function testFormTokenRoundTrip(): void
    {
        $controller = $this->makeController('/register');
        $request = $controller->getRequest();
        $token = $controller->formTokenData('/register', ['username', 'email']);

        $data = [
            'username' => 'name',
            'email' => 'e@example.com',
            '_Token' => $token,
        ];

        $validator = new FormProtector();
        $this->assertTrue($validator->validate($data, '/register', $request->getSession()->id()));
    }

    /**
     * Tampered data fails token validation.
     *
     * @return void
     */
    public function testFormTokenRejectsTamperedData(): void
    {
        $controller = $this->makeController('/register');
        $request = $controller->getRequest();
        $token = $controller->formTokenData('/register', ['username']);

        $data = [
            'username' => 'name',
            'injected' => 'nope',
            '_Token' => $token,
        ];

        $validator = new FormProtector();
        $this->assertFalse($validator->validate($data, '/register', $request->getSession()->id()));
    }

    /**
     * Tokens are bound to the target URL.
     *
     * @return void
     */
    public function testFormTokenRejectsForeignUrl(): void
    {
        $controller = $this->makeController('/register');
        $request = $controller->getRequest();
        $token = $controller->formTokenData('/register', ['username']);

        $validator = new FormProtector();
        $this->assertFalse($validator->validate(
            ['username' => 'name', '_Token' => $token],
            '/login',
            $request->getSession()->id(),
        ));
    }

    /**
     * Inertia visits with an explicit page return it as JSON.
     *
     * @return void
     */
    public function testRenderReturnsExplicitPageForInertiaVisits(): void
    {
        $controller = $this->makeController('/users/login', ['X-Inertia' => 'true']);
        $page = Inertia::getInstance()->render('Users/Login', ['user' => ['name' => 'Evgeny']]);
        $controller->set('inertiaPage', $page);

        $response = $controller->render();

        $this->assertSame(200, $response->getStatusCode());
        $data = $this->json($response);
        $this->assertSame('Users/Login', $data['component']);
        $this->assertSame(['name' => 'Evgeny'], $data['props']['user']);
    }

    /**
     * Inertia visits without an explicit page build it by convention.
     *
     * @return void
     */
    public function testRenderBuildsConventionPageForInertiaVisits(): void
    {
        $controller = $this->makeController('/users/login', ['X-Inertia' => 'true']);
        $controller->setRequest(
            $controller->getRequest()->withParam('controller', 'Users')->withParam('action', 'login'),
        );
        $controller->set('user', ['name' => 'Evgeny']);
        $controller->set('_secret', 'hidden');

        $response = $controller->render();

        $data = $this->json($response);
        $this->assertSame('Users/Login', $data['component']);
        $this->assertSame(['name' => 'Evgeny'], $data['props']['user']);
        $this->assertArrayNotHasKey('_secret', $data['props']);
    }

    /**
     * Render preserves a non-200 status set during the action.
     *
     * @return void
     */
    public function testRenderPreservesValidationStatus(): void
    {
        $controller = $this->makeController('/users/login', ['X-Inertia' => 'true']);
        $controller->setResponse($controller->getResponse()->withStatus(422));

        $response = $controller->render();

        $this->assertSame(422, $response->getStatusCode());
    }

    /**
     * A beforeRender result short-circuits the page build.
     *
     * @return void
     */
    public function testRenderHonorsBeforeRenderResult(): void
    {
        $controller = $this->makeController('/users/login', ['X-Inertia' => 'true']);
        $redirect = $controller->redirect('/users/profile');
        $controller->getEventManager()->on(
            'Controller.beforeRender',
            function (Event $event) use ($redirect): void {
                $event->setResult($redirect);
            },
        );

        $this->assertSame($redirect, $controller->render());
    }
}
