<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Validation;

use Cake\Controller\Exception\InvalidParameterException;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use Crustum\InertiaCakephp\Validation\RequestData;
use Crustum\InertiaCakephp\Validation\RequestValidationException;
use Crustum\InertiaCakephp\Validation\ValidateRequest;
use ReflectionMethod;
use ReflectionParameter;
use stdClass;
use TestApp\Controller\PrecognitionWidgetsController;
use TestApp\Controller\Requests\PrecognitionWidgetData;

/**
 * Validating attribute resolution test.
 *
 * Parameters reflect the fixture controller actions — the realistic shapes
 * the attribute resolves in production — instead of local probe methods.
 */
final class ValidateRequestTest extends InertiaTestCase
{
    /**
     * Valid data resolves to the DTO without throwing.
     *
     * @return void
     */
    public function testResolveValid(): void
    {
        $request = (new ValidateRequest())->resolve($this->parameter('add'), $this->dataRequest());

        $this->assertInstanceOf(PrecognitionWidgetData::class, $request);
        $this->assertSame('Ada', $request->toArray()['name']);
    }

    /**
     * Invalid data throws the shared 422 exception.
     *
     * @return void
     */
    public function testResolveInvalidThrows(): void
    {
        $request = new ServerRequest([
            'url' => '/widgets',
            'environment' => ['REQUEST_METHOD' => 'POST'],
            'post' => ['email' => 'not-an-email'],
        ]);

        try {
            (new ValidateRequest())->resolve($this->parameter('add'), $request);
            $this->fail('RequestValidationException was not thrown.');
        } catch (RequestValidationException $requestValidationException) {
            $this->assertSame(['name', 'email'], array_keys($requestValidationException->getErrors()));
        }
    }

    /**
     * Validate-Only header narrows the thrown errors.
     *
     * @return void
     */
    public function testResolveValidateOnly(): void
    {
        $request = new ServerRequest([
            'url' => '/widgets',
            'environment' => ['REQUEST_METHOD' => 'POST'],
            'post' => ['email' => 'not-an-email'],
        ]);
        $request = $request->withHeader('Precognition-Validate-Only', 'email');

        try {
            (new ValidateRequest())->resolve($this->parameter('add'), $request);
            $this->fail('RequestValidationException was not thrown.');
        } catch (RequestValidationException $requestValidationException) {
            $this->assertSame(['email'], array_keys($requestValidationException->getErrors()));
        }
    }

    /**
     * Safe methods resolve without validating (display intents).
     *
     * @return void
     */
    public function testResolveSkipsValidationOnGet(): void
    {
        $request = new ServerRequest([
            'url' => '/widgets/add',
            'environment' => ['REQUEST_METHOD' => 'GET'],
            'post' => [],
        ]);

        $request = (new ValidateRequest())->resolve($this->parameter('add'), $request);

        $this->assertInstanceOf(PrecognitionWidgetData::class, $request);
    }

    /**
     * Non-contract classes fail resolution as a programming error.
     *
     * @return void
     */
    public function testResolveNonContractThrows(): void
    {
        $this->expectException(InvalidParameterException::class);
        (new ValidateRequest(stdClass::class))->resolve($this->parameter('add'), $this->dataRequest());
    }

    /**
     * Attribute parameters bind the shared request object.
     *
     * @return void
     */
    public function testResolveParserValid(): void
    {
        $parameter = $this->parameter('parser');
        $request = $this->attribute('parser')->resolve($parameter, $this->dataRequest());

        $this->assertInstanceOf(RequestData::class, $request);
        $this->assertSame('Ada', $request->toArray()['name']);
    }

    /**
     * Attribute parameters validate through the table rules.
     *
     * @return void
     */
    public function testResolveParserInvalidThrows(): void
    {
        $request = new ServerRequest([
            'url' => '/widgets',
            'environment' => ['REQUEST_METHOD' => 'POST'],
            'post' => ['email' => 'not-an-email'],
        ]);

        try {
            $this->attribute('parser')->resolve($this->parameter('parser'), $request);
            $this->fail('RequestValidationException was not thrown.');
        } catch (RequestValidationException $requestValidationException) {
            $this->assertSame(['name'], array_keys($requestValidationException->getErrors()));
        }
    }

    /**
     * Attribute parameters require the shared request object.
     *
     * @return void
     */
    public function testResolveParserConflictThrows(): void
    {
        $this->expectException(InvalidParameterException::class);
        $this->attribute('parserConflict')->resolve($this->parameter('parserConflict'), $this->dataRequest());
    }

    /**
     * Instantiate the attribute declared on a fixture action.
     *
     * Mirrors the factory, which resolves through the action attribute
     * instance instead of a blank one.
     *
     * @param string $method Fixture action name
     * @return \Crustum\InertiaCakephp\Validation\ValidateRequest Attribute
     */
    private function attribute(string $method): ValidateRequest
    {
        $attributes = $this->parameter($method)->getAttributes(ValidateRequest::class);

        return $attributes[0]->newInstance();
    }

    /**
     * Reflect a fixture action parameter.
     *
     * @param string $method Fixture action name
     * @return ReflectionParameter Action parameter
     */
    private function parameter(string $method): ReflectionParameter
    {
        return (new ReflectionMethod(PrecognitionWidgetsController::class, $method))->getParameters()[0];
    }

    /**
     * Build a valid data request.
     *
     * @return \Cake\Http\ServerRequest Valid request
     */
    private function dataRequest(): ServerRequest
    {
        return new ServerRequest([
            'url' => '/widgets',
            'environment' => ['REQUEST_METHOD' => 'POST'],
            'post' => ['name' => 'Ada', 'email' => 'ada@example.com'],
        ]);
    }
}
