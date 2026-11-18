<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\View;

use Crustum\InertiaCakephp\Support\Header;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use Crustum\InertiaCakephp\View\InertiaJsonView;

/**
 * Inertia JSON view test.
 */
class InertiaJsonViewTest extends InertiaTestCase
{
    /**
     * Create a view for the request.
     *
     * @param array<string, mixed> $vars View vars
     * @param array<string, string> $headers Headers
     * @param array<string, mixed> $params Request params
     * @return \Crustum\InertiaCakephp\View\InertiaJsonView
     */
    protected function makeView(array $vars = [], array $headers = [], array $params = []): InertiaJsonView
    {
        $request = $this->makeRequest('/users', 'GET', $headers);
        $request = $request->withAttribute('params', $params + [
            'controller' => 'Users',
            'action' => 'index',
            'plugin' => null,
        ]);

        $view = new InertiaJsonView($request, null, null, ['serialize' => true]);
        $view->set($vars);

        return $view;
    }

    /**
     * Page serializes component, URL, and props.
     *
     * @return void
     */
    public function testPageSerializes(): void
    {
        $output = $this->makeView(['users' => [['name' => 'Evgeny']]])->render();
        $page = (array)json_decode($output, true);

        $this->assertSame('Users/Index', $page['component']);
        $this->assertSame('/users', $page['url']);
        $this->assertSame([['name' => 'Evgeny']], $page['props']['users']);
    }

    /**
     * Partial data header filters props.
     *
     * @return void
     */
    public function testPartialDataHeaderFiltersProps(): void
    {
        $output = $this->makeView(
            ['users' => [['name' => 'Evgeny']], 'org' => 'Acme'],
            [Header::PARTIAL_ONLY => 'users'],
        )->render();
        $page = (array)json_decode($output, true);

        $this->assertSame([['name' => 'Evgeny']], $page['props']['users']);
        $this->assertArrayNotHasKey('org', $page['props']);
    }

    /**
     * Explicit component wins over convention.
     *
     * @return void
     */
    public function testExplicitComponentWins(): void
    {
        $output = $this->makeView(['component' => 'User/Edit'])->render();
        $page = (array)json_decode($output, true);

        $this->assertSame('User/Edit', $page['component']);
    }
}
