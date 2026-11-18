<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Error;

use Crustum\InertiaCakephp\Error\InertiaExceptionRenderer;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use Crustum\InertiaCakephp\Validation\RequestValidationException;

/**
 * Validation failure rendering test.
 */
final class InertiaExceptionRendererValidationTest extends InertiaTestCase
{
    /**
     * The shared exception renders the compatible JSON shape.
     *
     * @return void
     */
    public function testValidationFailureRendersJson(): void
    {
        $errors = ['email' => ['The provided value must be an e-mail address']];
        $exception = new RequestValidationException($errors);
        $renderer = new InertiaExceptionRenderer(
            $exception,
            $this->makeRequest('/widgets', 'POST'),
            [],
        );

        $response = $renderer->render();

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('application/json', $response->getHeaderLine('Content-Type'));
        $this->assertSame(
            ['message' => 'The given data was invalid.', 'errors' => $errors],
            json_decode((string)$response->getBody(), true),
        );
    }

    /**
     * Precognitive visits keep the precognition response header.
     *
     * @return void
     */
    public function testValidationFailureKeepsPrecognitionHeader(): void
    {
        $exception = new RequestValidationException(['name' => ['This field is required']]);
        $request = $this->makeRequest('/widgets', 'POST')->withHeader('Precognition', 'true');
        $renderer = new InertiaExceptionRenderer($exception, $request, []);

        $response = $renderer->render();

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('true', $response->getHeaderLine('Precognition'));
    }
}
