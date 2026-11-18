<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase;

use Cake\TestSuite\TestCase;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Page\Page;
use Crustum\InertiaCakephp\Page\PageFactory;
use LogicException;

/**
 * Inertia locator test.
 */
class InertiaTest extends TestCase
{
    /**
     * Reset the locator after each test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Inertia::setInstance(null);
        parent::tearDown();
    }

    /**
     * Locator returns a page factory.
     *
     * @return void
     */
    public function testGetInstanceReturnsAPageFactory(): void
    {
        $this->assertInstanceOf(PageFactory::class, Inertia::getInstance());
    }

    /**
     * Locator returns the configured instance.
     *
     * @return void
     */
    public function testSetInstanceOverridesTheInstance(): void
    {
        $factory = new PageFactory();
        Inertia::setInstance($factory);

        $this->assertSame($factory, Inertia::getInstance());
    }

    /**
     * Static calls proxy to the shared factory.
     *
     * @return void
     */
    public function testStaticCallsProxyToTheSharedFactory(): void
    {
        $page = Inertia::render('User/Edit', ['user' => 'Evgeny']);

        $this->assertInstanceOf(Page::class, $page);
        $this->assertSame('User/Edit', $page->getComponent());
    }

    /**
     * Unknown methods throw.
     *
     * @return void
     */
    public function testUnknownMethodsThrow(): void
    {
        $this->expectException(LogicException::class);

        Inertia::doesNotExist();
    }
}
