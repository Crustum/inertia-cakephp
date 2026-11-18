<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\View;

use Cake\Core\Configure;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use Crustum\InertiaCakephp\View\InertiaView;
use TestApp\Support\HostAppView;

/**
 * Inertia view test.
 */
class InertiaViewTest extends InertiaTestCase
{
    /**
     * Set up template paths.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        Configure::write('App.paths.templates', [TESTS . 'TestApp' . DS . 'templates' . DS]);
    }

    /**
     * Create a view for the request.
     *
     * @param array<string, mixed> $vars View vars
     * @param array<string, mixed> $params Request params
     * @return \Crustum\InertiaCakephp\View\InertiaView
     */
    protected function makeView(array $vars = [], array $params = []): InertiaView
    {
        $request = $this->makeRequest('/users');
        $request = $request->withAttribute('params', $params + [
            'controller' => 'Users',
            'action' => 'index',
            'plugin' => null,
        ]);

        $view = new InertiaView($request, null, null, [
            'inertia' => true,
            'template' => 'inertia_test',
            'templatePath' => 'Pages',
        ]);
        $view->set($vars);

        return $view;
    }

    /**
     * Without the marker the view renders plain HTML.
     *
     * @return void
     */
    public function testWithoutMarkerRendersPlainTemplate(): void
    {
        $request = $this->makeRequest('/users');
        $request = $request->withAttribute('params', [
            'controller' => 'Users',
            'action' => 'index',
            'plugin' => null,
        ]);

        $view = new InertiaView($request, null, null, [
            'template' => 'plain_test',
            'templatePath' => 'Pages',
        ]);
        $view->set(['users' => [['name' => 'Evgeny']]]);

        $output = $view->render('plain_test', false);

        $this->assertStringContainsString('plain', $output);
    }

    /**
     * Component and props come from the controller and action by convention.
     *
     * @return void
     */
    public function testComponentComesFromConvention(): void
    {
        $output = $this->makeView(['users' => [['name' => 'Evgeny']]])->render('inertia_test', false);
        $page = (array)json_decode($output, true);

        $this->assertSame('Users/Index', $page['component']);
        $this->assertSame([['name' => 'Evgeny']], $page['props']['users']);
        $this->assertSame('/users', $page['url']);
    }

    /**
     * Explicit component view var wins over convention.
     *
     * @return void
     */
    public function testExplicitComponentWins(): void
    {
        $output = $this->makeView(['component' => 'User/Edit', 'user' => ['name' => 'Evgeny']])->render('inertia_test', false);
        $page = (array)json_decode($output, true);

        $this->assertSame('User/Edit', $page['component']);
        $this->assertSame(['name' => 'Evgeny'], $page['props']['user']);
        $this->assertArrayNotHasKey('component', $page['props']);
    }

    /**
     * Reserved vars are excluded from props.
     *
     * @return void
     */
    public function testReservedVarsAreExcluded(): void
    {
        $output = $this->makeView(['user' => 'Evgeny', 'page' => 'ignored'])->render('inertia_test', false);
        $page = (array)json_decode($output, true);

        $this->assertSame('Evgeny', $page['props']['user']);
        $this->assertIsArray($page['props']);
    }

    /**
     * Explicit page objects render as-is.
     *
     * @return void
     */
    public function testExplicitPageRendersAsIs(): void
    {
        $page = $this->inertia->render('User/Edit', ['user' => 'Evgeny']);
        $output = $this->makeView(['inertiaPage' => $page])->render('inertia_test', false);
        $data = (array)json_decode($output, true);

        $this->assertSame('User/Edit', $data['component']);
    }

    /**
     * Host view with the trait keeps host initialization and builds pages by convention.
     *
     * @return void
     */
    public function testHostViewTraitKeepsHostInitialization(): void
    {
        $request = $this->makeRequest('/users');
        $request = $request->withAttribute('params', [
            'controller' => 'Users',
            'action' => 'index',
            'plugin' => null,
        ]);

        $view = new HostAppView($request, null, null, [
            'inertia' => true,
            'template' => 'inertia_test',
            'templatePath' => 'Pages',
        ]);
        $view->set(['users' => [['name' => 'Evgeny']]]);

        $this->assertTrue($view->hostInitialized);
        $this->assertTrue($view->helpers()->has('Html'));

        $page = (array)json_decode($view->render('inertia_test', false), true);

        $this->assertSame('Users/Index', $page['component']);
        $this->assertSame([['name' => 'Evgeny']], $page['props']['users']);
    }

    /**
     * Convention path (null view) renders the shared root template.
     *
     * @return void
     */
    public function testConventionPathRendersRootTemplate(): void
    {
        $request = $this->makeRequest('/users/login');
        $request = $request->withAttribute('params', [
            'controller' => 'Users',
            'action' => 'login',
            'plugin' => null,
        ]);

        $view = new InertiaView($request);
        $view->setConfig('inertia', true);
        $view->set(['user' => ['name' => 'Evgeny']]);

        $page = (array)json_decode($view->render(null, false), true);

        $this->assertSame('Inertia', $view->getTemplatePath());
        $this->assertSame('Users/Login', $page['component']);
        $this->assertSame(['name' => 'Evgeny'], $page['props']['user']);
    }

    /**
     * Entity view vars contribute errors and required flags on the convention path.
     *
     * @return void
     */
    public function testConventionPathMapsEntityFormState(): void
    {
        $locator = TableRegistry::getTableLocator();
        $table = $locator->get('Articles', [
            'table' => 'articles',
            'schema' => [
                'id' => ['type' => 'integer'],
                'title' => ['type' => 'string', 'length' => 255],
            ],
        ]);

        $validator = new Validator();
        $validator
            ->requirePresence('title', 'create')
            ->notEmptyString('title');
        $table->setValidator('default', $validator);

        try {
            $request = $this->makeRequest('/articles/add');
            $request = $request->withAttribute('params', [
                'controller' => 'Articles',
                'action' => 'add',
                'plugin' => null,
            ]);

            $entity = $table->newEmptyEntity();
            $entity->setError('title', ['_empty' => 'Required']);

            $view = new InertiaView($request);
            $view->setConfig('inertia', true);
            $view->set(['article' => $entity]);

            $page = (array)json_decode($view->render(null, false), true);

            $this->assertSame('Articles/Add', $page['component']);
            $this->assertSame(['title' => ['Required']], $page['props']['errors']);
            $this->assertSame(['title'], $page['props']['required']);
        } finally {
            $locator->remove('Articles');
        }
    }
}
