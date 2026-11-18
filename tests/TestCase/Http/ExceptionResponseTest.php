<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Http;

use Cake\Http\Response;
use Crustum\InertiaCakephp\Http\ExceptionResponse;
use Crustum\InertiaCakephp\Support\Header;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use RuntimeException;
use TestApp\Support\HttpExceptionMiddleware;

/**
 * Exception response test.
 */
class ExceptionResponseTest extends InertiaTestCase
{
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
     * No handler returns null.
     *
     * @return void
     */
    public function testNoHandlerReturnsNull(): void
    {
        $request = $this->makeRequest('/', 'GET', ['X-Inertia' => 'true']);

        $this->assertNull($this->inertia->handleException(new RuntimeException('Boom'), $request, 500));
    }

    /**
     * Exceptions can render Inertia pages.
     *
     * @return void
     */
    public function testExceptionsCanRenderInertiaPages(): void
    {
        $this->inertia->handleExceptionsUsing(fn(ExceptionResponse $response): ExceptionResponse => $response->render('Error', [
            'status' => $response->statusCode(),
            'message' => $response->exception->getMessage(),
        ]));

        $request = $this->makeRequest('/', 'GET', ['X-Inertia' => 'true']);
        $response = $this->inertia->handleException(new RuntimeException('Something went wrong'), $request, 500);
        assert($response instanceof Response);

        $this->assertSame(500, $response->getStatusCode());
        $page = $this->json($response);
        $this->assertSame('Error', $page['component']);
        $this->assertSame(500, $page['props']['status']);
        $this->assertSame('Something went wrong', $page['props']['message']);
    }

    /**
     * Exceptions can return redirects.
     *
     * @return void
     */
    public function testExceptionsCanReturnRedirects(): void
    {
        $this->inertia->handleExceptionsUsing(function (ExceptionResponse $response): Response|ExceptionResponse {
            if ($response->statusCode() === 419) {
                return (new Response())->withStatus(302)->withLocation('/login');
            }

            return $response->render('Error', ['status' => $response->statusCode()]);
        });

        $request = $this->makeRequest('/', 'GET', ['X-Inertia' => 'true']);
        $response = $this->inertia->handleException(new RuntimeException('Expired'), $request, 419);
        assert($response instanceof Response);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('/login', $response->getHeaderLine('Location'));
    }

    /**
     * Exceptions can fall through to default.
     *
     * @return void
     */
    public function testExceptionsCanFallThroughToDefault(): void
    {
        $this->inertia->handleExceptionsUsing(function (ExceptionResponse $response): ?ExceptionResponse {
            if ($response->statusCode() === 500) {
                return null;
            }

            return $response->render('Error', ['status' => $response->statusCode()]);
        });

        $request = $this->makeRequest('/', 'GET', ['X-Inertia' => 'true']);

        $this->assertNull($this->inertia->handleException(new RuntimeException('Boom'), $request, 500));
    }

    /**
     * Exceptions with shared data from an explicit middleware.
     *
     * @return void
     */
    public function testExceptionsWithSharedDataFromExplicitMiddleware(): void
    {
        $this->inertia->handleExceptionsUsing(fn(ExceptionResponse $response): ExceptionResponse => $response->render('Error', ['status' => $response->statusCode()])
            ->usingMiddleware(HttpExceptionMiddleware::class)
            ->withSharedData());

        $request = $this->makeRequest('/', 'GET', ['X-Inertia' => 'true']);
        $response = $this->inertia->handleException(new RuntimeException('Boom'), $request, 500);
        assert($response instanceof Response);

        $this->assertSame(500, $response->getStatusCode());
        $page = $this->json($response);
        $this->assertSame('Error', $page['component']);
        $this->assertSame(500, $page['props']['status']);
        $this->assertSame('My App', $page['props']['appName']);
    }

    /**
     * Exceptions without shared data.
     *
     * @return void
     */
    public function testExceptionsWithoutSharedData(): void
    {
        $this->inertia->handleExceptionsUsing(fn(ExceptionResponse $response): ExceptionResponse => $response->render('Error', ['status' => $response->statusCode()]));

        $request = $this->makeRequest('/missing', 'GET', ['X-Inertia' => 'true']);
        $response = $this->inertia->handleException(new RuntimeException('Missing'), $request, 404);
        assert($response instanceof Response);

        $this->assertSame(404, $response->getStatusCode());
        $page = $this->json($response);
        $this->assertSame('Error', $page['component']);
        $this->assertSame(404, $page['props']['status']);
        $this->assertArrayNotHasKey('appName', $page['props']);
    }

    /**
     * Exceptions with a custom root view.
     *
     * @return void
     */
    public function testExceptionsWithCustomRootView(): void
    {
        $this->inertia->handleExceptionsUsing(fn(ExceptionResponse $response): ExceptionResponse => $response->render('Error', ['status' => $response->statusCode()])
            ->rootView('custom'));

        $request = $this->makeRequest('/', 'GET', ['X-Inertia' => 'true']);
        $response = $this->inertia->handleException(new RuntimeException('Boom'), $request, 500);
        assert($response instanceof Response);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame('custom', $this->inertia->getRootView());
        $this->assertSame('Error', $this->json($response)['component']);
    }

    /**
     * The response carries the Inertia header.
     *
     * @return void
     */
    public function testResponseCarriesInertiaHeader(): void
    {
        $this->inertia->handleExceptionsUsing(fn(ExceptionResponse $response): ExceptionResponse => $response->render('Error', ['status' => $response->statusCode()]));

        $request = $this->makeRequest('/', 'GET', ['X-Inertia' => 'true']);
        $response = $this->inertia->handleException(new RuntimeException('Boom'), $request, 500);
        assert($response instanceof Response);

        $this->assertSame('true', $response->getHeaderLine(Header::INERTIA));
    }
}
