<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Controller\Component;

use Cake\Controller\Component\FormProtectionComponent;
use Cake\Event\Event;
use Cake\Form\FormProtector;
use Cake\Http\ServerRequest;
use Cake\Routing\Router;
use Cake\Utility\Security;
use Crustum\InertiaCakephp\Controller\Component\InertiaFormProtectionComponent;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use TestApp\Controller\PrecognitionWidgetsController;

/**
 * FormProtection component test.
 *
 * Covers the bypass allowlist for request-object actions, the generic page
 * token round-trip, and the explicit locked presets for plugin actions.
 */
class InertiaFormProtectionComponentTest extends InertiaTestCase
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
     * Build the fixture controller for an action.
     *
     * @param string $action Action name
     * @param array<string, mixed> $componentConfig Component config
     * @return \TestApp\Controller\PrecognitionWidgetsController Controller
     */
    protected function makeController(string $action, array $componentConfig = []): PrecognitionWidgetsController
    {
        $request = $this->makeRequest('/widgets/add', 'GET')->withParam('action', $action);
        $controller = new PrecognitionWidgetsController($request);
        $controller->loadComponent('FormProtection');
        $controller->loadComponent(InertiaFormProtectionComponent::class, $componentConfig);

        return $controller;
    }

    /**
     * Read the token target URL for a request.
     *
     * @param \Cake\Http\ServerRequest $request Request
     * @return string URL
     */
    protected function targetUrl(ServerRequest $request): string
    {
        return Router::url($request->getRequestTarget());
    }

    /**
     * Request actions unlock their validator fields.
     *
     * @return void
     */
    public function testRequestActionUnlocksValidatorFields(): void
    {
        $controller = $this->makeController('add');
        $formProtection = $controller->components()->get('FormProtection');
        assert($formProtection instanceof FormProtectionComponent);

        $unlocked = $formProtection->getConfig('unlockedFields');
        $this->assertContains('name', $unlocked);
        $this->assertContains('email', $unlocked);
    }

    /**
     * Attribute parameters unlock table fields of the shared request object.
     *
     * @return void
     */
    public function testAttributeParamsUnlockTableFields(): void
    {
        $controller = $this->makeController('parser');
        $formProtection = $controller->components()->get('FormProtection');
        assert($formProtection instanceof FormProtectionComponent);

        $unlocked = $formProtection->getConfig('unlockedFields');
        $this->assertContains('name', $unlocked);
    }

    /**
     * The generic token validates unlocked data and rejects extra fields.
     *
     * @return void
     */
    public function testRequestTokenRoundTrip(): void
    {
        $controller = $this->makeController('add');
        $controller->components()->get(InertiaFormProtectionComponent::class)
            ->beforeRender(new Event('Controller.beforeRender', $controller));

        $vars = $controller->viewBuilder()->getVars();
        $this->assertArrayHasKey('formToken', $vars);

        $request = $controller->getRequest();
        $formProtection = $controller->components()->get('FormProtection');
        assert($formProtection instanceof FormProtectionComponent);
        $unlocked = (array)$formProtection->getConfig('unlockedFields');
        $protector = new FormProtector(['unlockedFields' => $unlocked]);

        $data = ['name' => 'Ada', 'email' => 'a@example.com', '_Token' => $vars['formToken']];
        $this->assertTrue($protector->validate($data, $this->targetUrl($request), $request->getSession()->id()));

        $tampered = $data + ['injected' => 'nope'];
        $this->assertFalse($protector->validate($tampered, $this->targetUrl($request), $request->getSession()->id()));
    }

    /**
     * Configured actions keep explicit locked tokens.
     *
     * @return void
     */
    public function testPresetActionKeepsLockedToken(): void
    {
        $controller = $this->makeController('register', [
            'fields' => ['register' => ['username', 'email']],
        ]);
        $controller->components()->get(InertiaFormProtectionComponent::class)
            ->beforeRender(new Event('Controller.beforeRender', $controller));

        $vars = $controller->viewBuilder()->getVars();
        $this->assertArrayHasKey('formToken', $vars);

        $request = $controller->getRequest();
        $protector = new FormProtector();
        $data = ['username' => 'ada', 'email' => 'a@example.com', '_Token' => $vars['formToken']];
        $this->assertTrue($protector->validate($data, $this->targetUrl($request), $request->getSession()->id()));

        unset($data['email']);
        $this->assertFalse($protector->validate($data, $this->targetUrl($request), $request->getSession()->id()));
    }

    /**
     * Unknown actions stay tokenless.
     *
     * @return void
     */
    public function testUnknownActionSetsNoToken(): void
    {
        $controller = $this->makeController('missing');
        $controller->components()->get(InertiaFormProtectionComponent::class)
            ->beforeRender(new Event('Controller.beforeRender', $controller));

        $this->assertArrayNotHasKey('formToken', $controller->viewBuilder()->getVars());
    }
}
