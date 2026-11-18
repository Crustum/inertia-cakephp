<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\DevTool;

use Cake\Core\Configure;
use Cake\Http\Response;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Middleware\InertiaMiddleware;

/**
 * Recorder resilience test.
 */
class RecorderResilienceTest extends DevToolTestCase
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
    }

    /**
     * A misconfigured except list does not break the response.
     *
     * @return void
     */
    public function testMisconfiguredExceptListDoesNotBreakTheResponse(): void
    {
        Configure::write('InertiaCakephp.devtools.except', 'not-an-array');

        $request = $this->makeRequest('/devtools-misconfigured', 'GET', ['X-Inertia' => 'true']);
        $response = $this->runMiddleware(new InertiaMiddleware(), $request, fn($request): Response => Inertia::getInstance()->toCakeResponse(
            Inertia::getInstance()->render('Users/Index', ['name' => 'Alice']),
            $request,
        ));

        $this->assertSame(200, $response->getStatusCode());

        $json = json_decode((string)$response->getBody(), true);
        $this->assertSame('Alice', $json['props']['name']);
    }
}
