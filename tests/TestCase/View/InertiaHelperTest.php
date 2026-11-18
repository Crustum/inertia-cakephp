<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\View;

use Cake\Core\Container;
use Cake\View\View;
use Crustum\InertiaCakephp\Ssr\Gateway;
use Crustum\InertiaCakephp\Support\ContainerRegistry;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use Crustum\InertiaCakephp\View\Helper\InertiaHelper;
use TestApp\Support\CountingGateway;
use TestApp\Support\FakeGateway;

/**
 * Inertia helper test.
 */
class InertiaHelperTest extends InertiaTestCase
{
    /**
     * Example page object.
     *
     * @var array<string, mixed>
     */
    protected const EXAMPLE_PAGE = ['component' => 'Foo/Bar', 'props' => ['foo' => 'bar'], 'url' => '/test', 'version' => ''];

    /**
     * Bind the gateway.
     *
     * @param \Crustum\InertiaCakephp\Ssr\Gateway $gateway Gateway
     * @return void
     */
    protected function bindGateway(Gateway $gateway): void
    {
        $container = new Container();
        $container->add(Gateway::class, $gateway);
        ContainerRegistry::setInstance($container);
    }

    /**
     * Create a helper.
     *
     * @return \Crustum\InertiaCakephp\View\Helper\InertiaHelper
     */
    protected function makeHelper(): InertiaHelper
    {
        $view = new View($this->makeRequest('/test'));

        return new InertiaHelper($view);
    }

    /**
     * Root renders the client element when SSR is disabled.
     *
     * @return void
     */
    public function testRootRendersClientElementWhenSsrIsDisabled(): void
    {
        $this->bindGateway(new FakeGateway());

        $html = $this->makeHelper()->root(static::EXAMPLE_PAGE);

        $this->assertSame(
            '<script data-page="app" type="application/json">{"component":"Foo\/Bar","props":{"foo":"bar"},"url":"\/test","version":""}</script><div id="app"></div>',
            $html,
        );
    }

    /**
     * Root renders SSR body when enabled.
     *
     * @return void
     */
    public function testRootRendersSsrBodyWhenEnabled(): void
    {
        $this->bindGateway(new CountingGateway());

        $this->assertSame(
            '<p>This is some example SSR content</p>',
            $this->makeHelper()->root(static::EXAMPLE_PAGE),
        );
    }

    /**
     * Root accepts a custom id.
     *
     * @return void
     */
    public function testRootAcceptsCustomId(): void
    {
        $this->bindGateway(new FakeGateway());

        $html = $this->makeHelper()->root(static::EXAMPLE_PAGE, 'custom');

        $this->assertStringContainsString('<div id="custom"></div>', $html);
        $this->assertStringContainsString('data-page="custom"', $html);
    }

    /**
     * Root escapes HTML tags in the page data.
     *
     * @return void
     */
    public function testRootEscapesHtmlTags(): void
    {
        $this->bindGateway(new FakeGateway());

        $page = ['component' => 'Foo/Bar', 'props' => ['foo' => '</script><!--<script>'], 'url' => '/test', 'version' => ''];
        $html = $this->makeHelper()->root($page);

        $this->assertStringContainsString('\u003C\/script\u003E\u003C!--\u003Cscript\u003E', $html);
        $this->assertStringNotContainsString('<!--', $html);
        $this->assertSame(1, substr_count($html, '</script>'));
    }

    /**
     * Head renders the fallback slot when SSR is disabled.
     *
     * @return void
     */
    public function testHeadRendersFallbackWhenSsrIsDisabled(): void
    {
        $this->bindGateway(new FakeGateway());

        $this->assertSame(
            '<title>Fallback Title</title>',
            $this->makeHelper()->head(static::EXAMPLE_PAGE, '<title>Fallback Title</title>'),
        );
    }

    /**
     * Head renders nothing without a slot when SSR is disabled.
     *
     * @return void
     */
    public function testHeadRendersNothingWithoutSlot(): void
    {
        $this->bindGateway(new FakeGateway());

        $this->assertSame('', $this->makeHelper()->head(static::EXAMPLE_PAGE));
    }

    /**
     * Head renders SSR head when enabled.
     *
     * @return void
     */
    public function testHeadRendersSsrHeadWhenEnabled(): void
    {
        $this->bindGateway(new CountingGateway());

        $this->assertSame(
            "<meta charset=\"UTF-8\" />\n<title inertia>Example SSR Title</title>\n",
            $this->makeHelper()->head(static::EXAMPLE_PAGE, '<title>Fallback</title>'),
        );
    }

    /**
     * SSR dispatches only once per request.
     *
     * @return void
     */
    public function testSsrDispatchesOnlyOncePerRequest(): void
    {
        $gateway = new CountingGateway();
        $this->bindGateway($gateway);
        $helper = $this->makeHelper();

        $helper->head(static::EXAMPLE_PAGE, '<title>Fallback</title>');
        $helper->root(static::EXAMPLE_PAGE);

        $this->assertSame(1, $gateway->times);
    }
}
