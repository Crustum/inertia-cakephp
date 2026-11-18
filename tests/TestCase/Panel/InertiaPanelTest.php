<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Panel;

use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Event\Event;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\DevTool\Collector;
use Crustum\InertiaCakephp\DevTool\DevTool;
use Crustum\InertiaCakephp\DevTool\SourceLocator;
use Crustum\InertiaCakephp\Page\Page;
use Crustum\InertiaCakephp\Panel\InertiaPanel;
use Crustum\InertiaCakephp\Support\Header;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;

/**
 * Tests for the DebugBar Inertia panel.
 */
class InertiaPanelTest extends InertiaTestCase
{
    /**
     * Panel under test.
     *
     * @var \Crustum\InertiaCakephp\Panel\InertiaPanel
     */
    protected InertiaPanel $panel;

    /**
     * Set up the panel.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->panel = new InertiaPanel();
        $this->panel->initialize();
    }

    /**
     * Reset shared recorder state.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        DevTool::setRecorder(null);

        parent::tearDown();
    }

    /**
     * Drive the panel through a controller shutdown.
     *
     * @param \Cake\Http\ServerRequest $request Request.
     * @param \Cake\Http\Response $response Response.
     * @return array<string, mixed>
     */
    protected function collect(ServerRequest $request, Response $response): array
    {
        $controller = new Controller($request, 'Pages');
        $controller->setResponse($response);

        $event = new Event('Controller.shutdown', $controller);
        $this->panel->startup(new Event('Controller.initialize', $controller));
        $this->panel->shutdown($event);

        return $this->panel->data();
    }

    /**
     * Non-Inertia requests collect an empty payload.
     *
     * @return void
     */
    public function testOtherRequestCollectsEmptyPayload(): void
    {
        $request = $this->makeRequest('/', 'GET');
        $response = (new Response())->withStringBody('<html></html>');

        $data = $this->collect($request, $response);

        $this->assertSame('other', $data['request']['kind']);
        $this->assertNull($data['page']['component']);
        $this->assertSame('', $this->panel->summary());
        $this->assertSame('Inertia', $this->panel->title());
        $this->assertSame('Crustum/InertiaCakephp.inertia_panel', $this->panel->elementName());
    }

    /**
     * Inertia visits fall back to parsing the JSON response body.
     *
     * @return void
     */
    public function testVisitFromJsonResponseFallback(): void
    {
        $request = $this->makeRequest('/users', 'GET', [Header::INERTIA => 'true']);
        $body = json_encode([
            'component' => 'Users/Index',
            'props' => ['users' => [['name' => 'Ada']], 'page' => 2],
            'url' => '/users',
            'version' => 'v1',
        ], JSON_THROW_ON_ERROR);
        $response = (new Response())
            ->withType('application/json')
            ->withStringBody($body)
            ->withHeader(Header::INERTIA, 'true');

        $data = $this->collect($request, $response);

        $this->assertSame('visit', $data['request']['kind']);
        $this->assertSame('Users/Index', $data['page']['component']);
        $this->assertSame(2, $data['counts']['props']);
        $this->assertStringContainsString('Users/Index', $this->panel->summary());
        $this->assertSame([['Ada'][0] ?? 'Ada'], [$data['propValues']['users'][0]['name'] ?? null]);
    }

    /**
     * Partial reloads expose the partial component and keys.
     *
     * @return void
     */
    public function testPartialKind(): void
    {
        $request = $this->makeRequest('/users', 'GET', [
            Header::INERTIA => 'true',
            Header::PARTIAL_COMPONENT => 'Users/Index',
            Header::PARTIAL_ONLY => 'users, meta',
        ]);
        $body = json_encode([
            'component' => 'Users/Index',
            'props' => ['users' => []],
            'url' => '/users',
            'version' => 'v1',
        ], JSON_THROW_ON_ERROR);
        $response = (new Response())
            ->withType('application/json')
            ->withStringBody($body)
            ->withHeader(Header::INERTIA, 'true');

        $data = $this->collect($request, $response);

        $this->assertSame('partial', $data['request']['kind']);
        $this->assertSame('Users/Index', $data['request']['partial']['component']);
        $this->assertSame(['users', 'meta'], $data['request']['partial']['only']);
    }

    /**
     * Recorder payloads win over response parsing and carry prop metadata.
     *
     * @return void
     */
    public function testRecorderPayloadPreferred(): void
    {
        $request = $this->makeRequest('/users', 'GET', [Header::INERTIA => 'true']);

        $recorder = DevTool::recorder($request);
        $this->assertNotNull($recorder);
        $page = new Page('Users/Index', ['auth' => ['user' => ['id' => 1]]], ['users' => []]);
        $recorder->pageRendering('Users/Index', $page, ['auth' => ['user' => ['id' => 1]]]);
        $recorder->propResolved('auth', ['user' => ['id' => 1]]);
        $recorder->propResolved('users', []);
        $recorder->pageRendered(
            $request,
            ['component' => 'Users/Index', 'url' => '/users', 'version' => 'v1'],
            ['auth' => ['user' => ['id' => 1]], 'users' => []],
        );

        $body = json_encode([
            'component' => 'Users/Index',
            'props' => ['auth' => ['user' => ['id' => 1]], 'users' => []],
            'url' => '/users',
            'version' => 'v1',
        ], JSON_THROW_ON_ERROR);
        $response = (new Response())
            ->withType('application/json')
            ->withStringBody($body)
            ->withHeader(Header::INERTIA, 'true');

        $data = $this->collect($request, $response);

        $this->assertSame('Users/Index', $data['page']['component']);
        $paths = array_column($data['props'], 'path');
        $this->assertContains('auth', $paths);
        $auth = null;
        foreach ($data['props'] as $prop) {
            $prop = (array)$prop;
            if (($prop['path'] ?? null) === 'auth') {
                $auth = $prop;
            }
        }

        $this->assertNotNull($auth);
        $this->assertTrue((bool)$auth['shared']);
        $this->assertSame(1, $data['counts']['shared']);
    }

    /**
     * Sensitive values are masked at collection time.
     *
     * @return void
     */
    public function testRedactsSensitiveValues(): void
    {
        Configure::write('InertiaCakephp.devtools.redact.keys', ['password']);
        $request = $this->makeRequest('/login', 'GET', [Header::INERTIA => 'true']);
        $body = json_encode([
            'component' => 'Auth/Login',
            'props' => ['password' => 'hunter2', 'name' => 'Ada'],
            'url' => '/login',
            'version' => 'v1',
        ], JSON_THROW_ON_ERROR);
        $response = (new Response())
            ->withType('application/json')
            ->withStringBody($body)
            ->withHeader(Header::INERTIA, 'true');

        $data = $this->collect($request, $response);

        $this->assertSame('[REDACTED]', $data['propValues']['password']);
        $this->assertSame('Ada', $data['propValues']['name']);
    }

    /**
     * Version conflicts resolve to the version kind with redirect facts.
     *
     * @return void
     */
    public function testVersionConflictKind(): void
    {
        $request = $this->makeRequest('/users', 'GET', [Header::INERTIA => 'true']);
        $response = (new Response())
            ->withStatus(409)
            ->withHeader(Header::VERSION, 'v2');

        $data = $this->collect($request, $response);

        $this->assertSame('version', $data['request']['kind']);
        $this->assertNotNull($data['request']['redirect']);
    }

    /**
     * Collector source locations survive the panel round-trip.
     *
     * @return void
     */
    public function testSourceFactsShape(): void
    {
        $collector = new Collector('Users/Index', new SourceLocator());
        $collector->setRenderSource('/app/src/Controller/UsersController.php', 42);

        $built = $collector->build();

        $this->assertSame(
            ['file' => '/app/src/Controller/UsersController.php', 'line' => 42],
            $built['renderSource'],
        );
    }
}
