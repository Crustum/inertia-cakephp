<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Error;

use Cake\Core\Configure;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Routing\Router;
use Crustum\InertiaCakephp\Error\InertiaExceptionRenderer;
use Crustum\InertiaCakephp\Http\ExceptionResponse;
use Crustum\InertiaCakephp\Support\Header;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use ReflectionMethod;
use RuntimeException;

/**
 * Inertia exception renderer test.
 */
class InertiaExceptionRendererTest extends InertiaTestCase
{
    /**
     * Decode a JSON response body.
     *
     * @param \Psr\Http\Message\ResponseInterface $response Response
     * @return array<string, mixed>
     */
    protected function json(mixed $response): array
    {
        return (array)json_decode((string)$response->getBody(), true);
    }

    /**
     * XHR visits render the Error page with the real status.
     *
     * @return void
     */
    public function testXhrRendersErrorPage(): void
    {
        Configure::write('debug', true);
        $request = $this->makeRequest('/missing', 'GET', [Header::INERTIA => 'true']);
        $renderer = new InertiaExceptionRenderer(new RuntimeException('Boom'), $request);

        $response = $renderer->render();

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame('true', $response->getHeaderLine(Header::INERTIA));
        $page = $this->json($response);
        $this->assertSame('Error', $page['component']);
        $this->assertSame(500, $page['props']['status']);
        $this->assertSame('Boom', $page['props']['message']);
        $this->assertSame('/missing', $page['props']['url']);
        $this->assertArrayHasKey('trace', $page['props']);
    }

    /**
     * Non-XHR visits fall through to stock HTML.
     *
     * @return void
     */
    public function testNonXhrFallsThroughToHtml(): void
    {
        $request = $this->makeRequest('/missing', 'GET');
        $renderer = new InertiaExceptionRenderer(new RuntimeException('Boom'), $request);

        $response = $renderer->render();

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame('', $response->getHeaderLine(Header::INERTIA));
    }

    /**
     * Console invocations without an HTTP request render text.
     *
     * @return void
     */
    public function testConsoleWithoutRequestRendersText(): void
    {
        Router::reload();
        $renderer = new InertiaExceptionRenderer(new RuntimeException('Boom'));

        $response = $renderer->render();
        $body = (string)$response->getBody();

        $this->assertSame('', $response->getHeaderLine(Header::INERTIA));
        $this->assertStringNotContainsString('<html', $body);
        $this->assertStringContainsString('Boom', $body);
    }

    /**
     * Production hides details behind the generic message.
     *
     * @return void
     */
    public function testProductionHidesDetails(): void
    {
        Configure::write('debug', false);
        $request = $this->makeRequest('/missing', 'GET', [Header::INERTIA => 'true']);
        $renderer = new InertiaExceptionRenderer(new RuntimeException('Secret'), $request);

        $page = $this->json($renderer->render());

        $this->assertSame('Error500', $page['component']);
        $this->assertSame(500, $page['props']['status']);
        $this->assertSame('An Internal Error Has Occurred.', $page['props']['message']);
        $this->assertArrayNotHasKey('trace', $page['props']);
        $this->assertArrayNotHasKey('template', $page['props']);
        $this->assertArrayNotHasKey('exception', $page['props']);
    }

    /**
     * Production client errors render the standalone 404 page.
     *
     * @return void
     */
    public function testProductionClientErrorRenders404Page(): void
    {
        Configure::write('debug', false);
        $request = $this->makeRequest('/missing', 'GET', [Header::INERTIA => 'true']);
        $renderer = new InertiaExceptionRenderer(new NotFoundException('Missing'), $request);

        $page = $this->json($renderer->render());

        $this->assertSame('Error404', $page['component']);
        $this->assertSame(404, $page['props']['status']);
        $this->assertArrayNotHasKey('trace', $page['props']);
    }

    /**
     * Custom handlers keep priority.
     *
     * @return void
     */
    public function testCustomHandlerKeepsPriority(): void
    {
        Configure::write('debug', true);
        $this->inertia->handleExceptionsUsing(
            fn(ExceptionResponse $response): Response => (new Response())
                ->withStatus(302)
                ->withLocation('/login'),
        );
        $request = $this->makeRequest('/locked', 'GET', [Header::INERTIA => 'true']);
        $renderer = new InertiaExceptionRenderer(new RuntimeException('Expired'), $request);

        $response = $renderer->render();

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('/login', $response->getHeaderLine('Location'));
    }

    /**
     * The degenerate [main] frame is dropped.
     *
     * @return void
     */
    public function testMainFrameIsDropped(): void
    {
        Configure::write('debug', true);
        $request = $this->makeRequest('/missing', 'GET', [Header::INERTIA => 'true']);
        $renderer = new InertiaExceptionRenderer(new RuntimeException('Boom'), $request);
        $page = $this->json($renderer->render());

        foreach ($page['props']['trace'] as $frame) {
            $this->assertNotSame('[main]', $frame['file'] ?? null);
        }
    }

    /**
     * Objects carry class, id and visibility like the core dump.
     *
     * Exercises the serializer directly: engine trace args are stripped
     * when `zend.exception_ignore_args=1` or when opcache inlines frames.
     *
     * @return void
     */
    public function testObjectNodesCarryClassIdAndVisibility(): void
    {
        Configure::write('debug', true);
        $request = $this->makeRequest('/fail', 'GET', [Header::INERTIA => 'true']);
        $renderer = new InertiaExceptionRenderer(new RuntimeException('Boom'), $request);

        $service = new class {
            public string $pub = 'a';

            protected string $prot = 'b';

            private string $priv = 'c';

            /**
             * Read all properties so rector does not treat them as unused.
             *
             * @return array<string, string>
             */
            public function toArray(): array
            {
                return ['pub' => $this->pub, 'prot' => $this->prot, 'priv' => $this->priv];
            }
        };
        $method = new ReflectionMethod(InertiaExceptionRenderer::class, 'serializeNode');
        $node = $method->invoke($renderer, $service, 0);

        $this->assertSame('object', $node['type']);
        $this->assertSame($service::class, $node['class']);
        $this->assertArrayHasKey('id', $node);
        $this->assertArrayHasKey('children', $node);

        $byKey = [];
        foreach ((array)$node['children'] as $child) {
            $this->assertArrayHasKey('key', $child);
            $this->assertArrayHasKey('visibility', $child);
            $this->assertArrayHasKey('node', $child);
            $byKey[$child['key']] = $child;
        }

        $this->assertArrayHasKey('pub', $byKey);
        $this->assertArrayHasKey('prot', $byKey);
        $this->assertArrayHasKey('priv', $byKey);
        $this->assertNull($byKey['pub']['visibility']);
        $this->assertSame('protected', $byKey['prot']['visibility']);
        $this->assertSame('private', $byKey['priv']['visibility']);
    }

    /**
     * Unserializable arguments do not break the payload.
     *
     * @return void
     */
    public function testUnserializableArgsDoNotBreakPayload(): void
    {
        Configure::write('debug', true);
        $thrower = static function (object $service): void {
            throw new RuntimeException('Boom');
        };
        try {
            $thrower(new Response());
        } catch (RuntimeException $runtimeException) {
            $request = $this->makeRequest('/fail', 'GET', [Header::INERTIA => 'true']);
            $renderer = new InertiaExceptionRenderer($runtimeException, $request);
            $page = $this->json($renderer->render());

            $this->assertSame('Error', $page['component']);
            $this->assertNotEmpty($page['props']['trace']);
            foreach ($page['props']['trace'] as $frame) {
                foreach ((array)($frame['args'] ?? []) as $arg) {
                    $this->assertIsArray($arg);
                    $this->assertArrayHasKey('type', $arg);
                }
            }

            return;
        }

        $this->fail('Exception was not thrown.');
    }
}
