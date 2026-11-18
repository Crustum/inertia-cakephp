<?php
declare(strict_types=1);

namespace TestApp\Controller;

use Cake\Controller\Controller;
use Cake\Http\Response;
use Crustum\InertiaCakephp\Inertia;

/**
 * Controller fixture for Inertia testing support.
 *
 * Renders fixed pages through the page factory so testing assertions can run
 * against real HTTP responses.
 */
class InertiaPagesController extends Controller
{
    /**
     * Render a page response.
     *
     * @param string $component Component name
     * @param array<array-key, mixed> $props Page props
     * @return \Cake\Http\Response
     */
    protected function page(string $component, array $props): Response
    {
        $factory = Inertia::getInstance();

        return $factory->toCakeResponse($factory->render($component, $props), $this->request);
    }

    /**
     * Render the basic example page.
     *
     * @return \Cake\Http\Response
     */
    public function example(): Response
    {
        return $this->page('foo', ['foo' => 'bar']);
    }

    /**
     * Render the page with optional props.
     *
     * @return \Cake\Http\Response
     */
    public function optional(): Response
    {
        return $this->page('foo', [
            'foo' => 'bar',
            'optional1' => Inertia::optional(fn(): string => 'baz'),
            'optional2' => Inertia::optional(fn(): string => 'qux'),
        ]);
    }

    /**
     * Render the page with deferred props.
     *
     * @return \Cake\Http\Response
     */
    public function deferred(): Response
    {
        return $this->page('foo', [
            'foo' => 'bar',
            'deferred1' => Inertia::defer(fn(): string => 'baz'),
            'deferred2' => Inertia::defer(fn(): string => 'qux', 'custom'),
            'deferred3' => Inertia::defer(fn(): string => 'quux', 'custom'),
        ]);
    }

    /**
     * Render the page with pending flash data.
     *
     * @return \Cake\Http\Response
     */
    public function flashPage(): Response
    {
        $factory = Inertia::getInstance();
        $page = $factory->render('foo')->flash([
            'message' => 'Hello World',
            'notification' => ['type' => 'success'],
        ]);

        return $factory->toCakeResponse($page, $this->request);
    }

    /**
     * Flash a message and redirect to the dashboard.
     *
     * @return \Cake\Http\Response
     */
    public function redirectFlash(): Response
    {
        Inertia::flash('message', 'Success!', $this->request);

        return $this->redirect('/dashboard');
    }

    /**
     * Render the dashboard page.
     *
     * @return \Cake\Http\Response
     */
    public function dashboard(): Response
    {
        return $this->page('Dashboard', []);
    }

    /**
     * Flash messages and redirect back.
     *
     * @return \Cake\Http\Response
     */
    public function flashBack(): Response
    {
        return Inertia::flash([
            'message' => 'User created!',
            'notification' => ['type' => 'success'],
        ], null, $this->request)->back($this->request);
    }

    /**
     * Render the page with big integers and big integer flash data.
     *
     * @return \Cake\Http\Response
     */
    public function bigInt(): Response
    {
        $factory = Inertia::getInstance();
        $page = $factory->render('foo', [
            'order' => ['id' => 900719925474099988, 'lines' => [['reference' => -900719925474099988]]],
        ])->flash('id', 900719925474099988)->preserveBigIntegers();

        return $factory->toCakeResponse($page, $this->request);
    }

    /**
     * Render the page with nested props.
     *
     * @return \Cake\Http\Response
     */
    public function nested(): Response
    {
        return $this->page('foo', [
            'bar' => ['baz' => 'qux'],
            'users' => [
                ['name' => 'John'],
                ['name' => 'Jane'],
            ],
        ]);
    }

    /**
     * Redirect to the dashboard through an intermediate redirect.
     *
     * @return \Cake\Http\Response
     */
    public function redirectIntermediate(): Response
    {
        return $this->redirect('/dashboard');
    }

    /**
     * Flash a message and redirect to the intermediate redirect.
     *
     * @return \Cake\Http\Response
     */
    public function redirectDouble(): Response
    {
        Inertia::flash('message', 'Success!', $this->request);

        return $this->redirect('/redirect-intermediate');
    }

    /**
     * Return a plain non-Inertia response.
     *
     * @return \Cake\Http\Response
     */
    public function plain(): Response
    {
        return $this->response->withStringBody('plain response')->withType('text/plain');
    }
}
