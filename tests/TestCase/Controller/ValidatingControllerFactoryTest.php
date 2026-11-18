<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Controller;

use Cake\Core\Container;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\Controller\ValidatingControllerFactory;
use Crustum\InertiaCakephp\Precognition\Precognition;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use Crustum\InertiaCakephp\Validation\RequestValidationException;
use TestApp\Controller\PrecognitionWidgetsController;

/**
 * Validating controller factory test.
 */
final class ValidatingControllerFactoryTest extends InertiaTestCase
{
    /**
     * Precognitive requests end as an empty success without running the action.
     *
     * @return void
     */
    public function testPrecognitiveValidAborts(): void
    {
        [$factory, $controller] = $this->factory('add', [
            'name' => 'Ada',
            'email' => 'ada@example.com',
        ], true);

        $response = $factory->invoke($controller);

        $this->assertFalse($controller->actionRan);
        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame('true', $response->getHeaderLine(Precognition::HEADER));
        $this->assertSame('true', $response->getHeaderLine(Precognition::SUCCESS_HEADER));
        $this->assertStringContainsString('Precognition', $response->getHeaderLine('Vary'));
    }

    /**
     * Precognitive failures throw the shared exception without running the action.
     *
     * @return void
     */
    public function testPrecognitiveInvalidThrows(): void
    {
        [$factory, $controller] = $this->factory('add', ['email' => 'not-an-email'], true);

        try {
            $factory->invoke($controller);
            $this->fail('RequestValidationException was not thrown.');
        } catch (RequestValidationException $requestValidationException) {
            $this->assertFalse($controller->actionRan);
            $this->assertArrayHasKey('name', $requestValidationException->getErrors());
        }
    }

    /**
     * Ordinary requests run the action with valid data.
     *
     * @return void
     */
    public function testNormalFlowRunsAction(): void
    {
        [$factory, $controller] = $this->factory('add', [
            'name' => 'Ada',
            'email' => 'ada@example.com',
        ], false);

        $response = $factory->invoke($controller);

        $this->assertTrue($controller->actionRan);
        $this->assertSame('ran:Ada', (string)$response->getBody());
    }

    /**
     * Ordinary requests validate too — the action never sees invalid data.
     *
     * @return void
     */
    public function testNormalFlowInvalidThrows(): void
    {
        [$factory, $controller] = $this->factory('add', ['email' => 'not-an-email'], false);

        try {
            $factory->invoke($controller);
            $this->fail('RequestValidationException was not thrown.');
        } catch (RequestValidationException) {
            $this->assertFalse($controller->actionRan);
        }
    }

    /**
     * Ordinary Inertia visits run the action even with invalid data.
     *
     * The page flow owns validation there: the action marshals, flashes,
     * and renders the 422 page instead of the factory short-circuiting
     * with a plain JSON body the client cannot render.
     *
     * @return void
     */
    public function testInertiaPageVisitRunsAction(): void
    {
        [$factory, $controller] = $this->factory('add', ['name' => 'Ada', 'email' => 'not-an-email'], false, [
            'X-Inertia' => 'true',
        ]);

        $response = $factory->invoke($controller);

        $this->assertTrue($controller->actionRan);
        $this->assertSame('ran:Ada', (string)$response->getBody());
    }

    /**
     * Precognitive requests skip the tamper check.
     *
     * The action never runs, so token longevity must not fail background
     * validation: a tokenless precognitive post still validates to 204.
     *
     * @return void
     */
    public function testPrecognitiveSkipsTamperCheck(): void
    {
        [$factory, $controller] = $this->factory('add', [
            'name' => 'Ada',
            'email' => 'ada@example.com',
        ], true);
        $controller->loadComponent('FormProtection');

        $response = $factory->invoke($controller);

        $this->assertFalse($controller->actionRan);
        $this->assertSame(204, $response->getStatusCode());
    }

    /**
     * Explicit attribute binding validates identically.
     *
     * @return void
     */
    public function testAttributeBinding(): void
    {
        [$factory, $controller] = $this->factory('attributed', ['name' => 'Ada'], true);

        $response = $factory->invoke($controller);

        $this->assertFalse($controller->actionRan);
        $this->assertSame(204, $response->getStatusCode());
    }

    /**
     * Build the factory and its controller for an action.
     *
     * @param string $action Fixture action name
     * @param array<string, mixed> $post Request data
     * @param bool $precognitive Flag as a precognitive visit
     * @param array<string, string> $headers Request headers
     * @return array{0: \Crustum\InertiaCakephp\Controller\ValidatingControllerFactory, 1: \TestApp\Controller\PrecognitionWidgetsController}
     */
    private function factory(string $action, array $post, bool $precognitive, array $headers = []): array
    {
        $request = new ServerRequest([
            'url' => '/precognition-widgets/' . $action,
            'environment' => ['REQUEST_METHOD' => 'POST'],
            'params' => [
                'plugin' => null,
                'controller' => 'PrecognitionWidgets',
                'action' => $action,
                'pass' => [],
            ],
            'post' => $post,
        ]);

        if ($precognitive) {
            $request = $request->withHeader('Precognition', 'true');
        }

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        $factory = new ValidatingControllerFactory(new Container());
        $controller = $factory->create($request);
        assert($controller instanceof PrecognitionWidgetsController);

        return [$factory, $controller];
    }
}
