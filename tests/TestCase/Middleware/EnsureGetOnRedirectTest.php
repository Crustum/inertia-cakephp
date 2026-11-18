<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Middleware;

use Cake\Http\Response;
use Crustum\InertiaCakephp\Middleware\EnsureGetOnRedirect;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use TestApp\Support\CallableHandler;

/**
 * Ensure GET on redirect test.
 */
class EnsureGetOnRedirectTest extends InertiaTestCase
{
    /**
     * Convert a redirect.
     *
     * @param string $method Method
     * @param array<string, string> $headers Headers
     * @param int $status Status
     * @return \Cake\Http\Response
     */
    protected function convert(string $method, array $headers = [], int $status = 302): Response
    {
        $middleware = new EnsureGetOnRedirect();
        $request = $this->makeRequest('/action', $method, $headers);

        $response = $middleware->process($request, new CallableHandler(
            fn(): Response => (new Response())->withStatus($status)->withLocation('/foo'),
        ));
        assert($response instanceof Response);

        return $response;
    }

    /**
     * Redirects after state-changing methods are converted to 303.
     *
     * @return void
     */
    public function testRedirectsAreConvertedTo303(): void
    {
        foreach (['PUT', 'PATCH', 'DELETE', 'QUERY'] as $method) {
            $response = $this->convert($method, ['X-Inertia' => 'true']);

            $this->assertSame(303, $response->getStatusCode(), "Failed for {$method}");
            $this->assertSame('/foo', $response->getHeaderLine('Location'));
        }
    }

    /**
     * GET redirects are untouched.
     *
     * @return void
     */
    public function testGetRedirectsAreUntouched(): void
    {
        $response = $this->convert('GET', ['X-Inertia' => 'true']);

        $this->assertSame(302, $response->getStatusCode());
    }

    /**
     * Non-Inertia redirects are untouched.
     *
     * @return void
     */
    public function testNonInertiaRedirectsAreUntouched(): void
    {
        $response = $this->convert('PUT');

        $this->assertSame(302, $response->getStatusCode());
    }

    /**
     * Non-redirects are untouched.
     *
     * @return void
     */
    public function testNonRedirectsAreUntouched(): void
    {
        $middleware = new EnsureGetOnRedirect();
        $request = $this->makeRequest('/action', 'PUT', ['X-Inertia' => 'true']);

        $response = $middleware->process($request, new CallableHandler(fn(): Response => new Response()));
        assert($response instanceof Response);

        $this->assertSame(200, $response->getStatusCode());
    }
}
