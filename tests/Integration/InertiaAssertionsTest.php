<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\Integration;

use Cake\Core\Configure;
use Cake\Routing\Router;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Support\ContainerRegistry;
use Crustum\InertiaCakephp\TestSuite\AssertableInertia;
use Crustum\InertiaCakephp\TestSuite\InertiaAssertionsTrait;
use PHPUnit\Framework\AssertionFailedError;

/**
 * Inertia assertions integration test.
 *
 * Exercises the trait against real HTTP through the middleware stack, and
 * ports the upstream redirect and macros scenarios.
 */
final class InertiaAssertionsTest extends TestCase
{
    use IntegrationTestTrait;
    use InertiaAssertionsTrait;

    /**
     * Set up routes, headers, and component checks.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        Inertia::setInstance(null);
        ContainerRegistry::setInstance(null);
        Configure::write('InertiaCakephp.testing.ensure_pages_exist', false);
    }

    /**
     * Reset routes and shared state.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Router::reload();
        Inertia::setInstance(null);
        ContainerRegistry::setInstance(null);

        parent::tearDown();
    }

    /**
     * Send an Inertia GET request.
     *
     * @param string $url URL
     * @return void
     */
    protected function inertiaGet(string $url): void
    {
        $this->configRequest(['headers' => [
            'X-Inertia' => 'true',
            'X-Requested-With' => 'XMLHttpRequest',
        ]]);
        $this->get($url);
    }

    /**
     * A plain page passes assertInertia without a callback.
     *
     * @return void
     */
    public function testTheViewIsServedByInertia(): void
    {
        $this->inertiaGet('/example-url');

        $this->assertInertia();
    }

    /**
     * A non-Inertia response fails assertInertia.
     *
     * @return void
     */
    public function testTheViewIsNotServedByInertia(): void
    {
        $this->inertiaGet('/plain-url');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Not a valid Inertia response.');

        $this->assertInertia();
    }

    /**
     * Callbacks receive an assertable page for scoped assertions.
     *
     * @return void
     */
    public function testItCanMakeInertiaAssertions(): void
    {
        $this->inertiaGet('/example-url');

        $success = false;

        $this->assertInertia(function (AssertableInertia $page) use (&$success): void {
            $this->assertInstanceOf(AssertableInertia::class, $page);
            $page->component('foo')->where('foo', 'bar');
            $success = true;
        });

        $this->assertTrue($success);
    }

    /**
     * The page converts to an array without page-only keys.
     *
     * @return void
     */
    public function testItCanRetrieveTheInertiaPage(): void
    {
        $this->inertiaGet('/example-url');

        $page = $this->inertiaPage();

        $this->assertSame('foo', $page['component']);
        $this->assertSame('bar', $page['props']['foo']);
        $this->assertArrayHasKey('errors', $page['props']);
        $this->assertSame('/example-url', $page['url']);
        $this->assertSame('', $page['version']);
        $this->assertArrayNotHasKey('encryptHistory', $page);
        $this->assertArrayNotHasKey('clearHistory', $page);
    }

    /**
     * Props resolve whole and by dot notation.
     *
     * @return void
     */
    public function testItCanRetrieveTheInertiaProps(): void
    {
        $this->inertiaGet('/nested-url');

        $props = $this->inertiaProps();

        $this->assertSame('qux', $props['bar']['baz']);
        $this->assertSame('John', $props['users'][0]['name']);
        $this->assertSame('qux', $this->inertiaProps('bar.baz'));
        $this->assertSame('John', $this->inertiaProps('users.0.name'));
    }

    /**
     * A partial reload round trip resolves only the requested props.
     *
     * @return void
     */
    public function testReloadingAPartialVisit(): void
    {
        $this->inertiaGet('/optional-url');

        $called = false;

        $this->assertInertia(function (AssertableInertia $page) use (&$called): void {
            $page->where('foo', 'bar');
            $page->missing('optional1');
            $page->reloadOnly('optional1', function (AssertableInertia $reloaded) use (&$called): void {
                $reloaded->missing('foo');
                $reloaded->where('optional1', 'baz');

                $called = true;
            });
        });

        $this->assertTrue($called);
    }

    /**
     * Deferred props load through follow-up reloads.
     *
     * @return void
     */
    public function testLoadingDeferredProps(): void
    {
        $this->inertiaGet('/deferred-url');

        $this->assertInertia(function (AssertableInertia $page): void {
            $page->missing('deferred1');
            $page->loadDeferredProps('custom', function (AssertableInertia $reloaded): void {
                $reloaded->missing('deferred1');
                $reloaded->where('deferred2', 'qux');
                $reloaded->where('deferred3', 'quux');
            });
        });
    }

    /**
     * Flash data asserts on the rendered page.
     *
     * @return void
     */
    public function testTheFlashDataCanBeAsserted(): void
    {
        $this->inertiaGet('/flash-page-url');

        $this->assertInertia(function (AssertableInertia $page): void {
            $page->hasFlash('message', 'Hello World');
            $page->hasFlash('notification.type', 'success');
            $page->missingFlash('other');
        });
    }

    /**
     * Flash data asserts on a redirect response through the session.
     *
     * @return void
     */
    public function testItCanAssertFlashDataOnRedirectResponses(): void
    {
        $this->configRequest(['headers' => ['X-Inertia' => 'true']]);
        $this->post('/flash-back');

        $this->assertRedirect('/');
        $this->assertInertiaFlash('message');
        $this->assertInertiaFlash('message', 'User created!');
        $this->assertInertiaFlash('notification.type', 'success');
        $this->assertInertiaFlashMissing('error');
        $this->assertInertiaFlashMissing('notification.other');
    }

    /**
     * A missing flash key fails with a clear message.
     *
     * @return void
     */
    public function testAssertHasInertiaFlashFailsWhenKeyIsMissing(): void
    {
        $this->configRequest(['headers' => ['X-Inertia' => 'true']]);
        $this->post('/flash-back');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Inertia Flash Data is missing key [other].');

        $this->assertInertiaFlash('other');
    }

    /**
     * A flash value mismatch fails with a clear message.
     *
     * @return void
     */
    public function testAssertHasInertiaFlashFailsWhenValueDoesNotMatch(): void
    {
        $this->configRequest(['headers' => ['X-Inertia' => 'true']]);
        $this->post('/flash-back');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Inertia Flash Data [message] does not match expected value.');

        $this->assertInertiaFlash('message', 'Different');
    }

    /**
     * An existing flash key fails the missing assertion.
     *
     * @return void
     */
    public function testAssertMissingInertiaFlashFailsWhenKeyExists(): void
    {
        $this->configRequest(['headers' => ['X-Inertia' => 'true']]);
        $this->post('/flash-back');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Inertia Flash Data has unexpected key [message].');

        $this->assertInertiaFlashMissing('message');
    }

    /**
     * Flash data survives a redirect through the session.
     *
     * CakePHP test sessions reset between requests, so the follow-up page
     * is covered by unit tests with seeded session data instead of a second
     * HTTP round trip.
     *
     * @return void
     */
    public function testTheFlashDataIsAvailableAfterRedirect(): void
    {
        $this->inertiaGet('/redirect-flash');

        $this->assertRedirect('/dashboard');
        $this->assertInertiaFlash('message', 'Success!');
    }

    /**
     * Flash data survives the first redirect of a redirect chain.
     *
     * @return void
     */
    public function testTheFlashDataIsAvailableAfterDoubleRedirect(): void
    {
        $this->inertiaGet('/redirect-double');

        $this->assertRedirect('/redirect-intermediate');
        $this->assertInertiaFlash('message', 'Success!');

        $this->inertiaGet('/redirect-intermediate');

        $this->assertRedirect('/dashboard');
    }

    /**
     * Big integers assert as integers through real HTTP.
     *
     * @return void
     */
    public function testBigIntegersAreAssertedAsIntegers(): void
    {
        $this->inertiaGet('/big-int-url');

        $this->assertInertia(function (AssertableInertia $page): void {
            $page
                ->where('order.id', 900719925474099988)
                ->where('order.lines.0.reference', -900719925474099988)
                ->hasFlash('id', 900719925474099988);
        });

        $this->assertSame(900719925474099988, $this->inertiaProps('order.id'));
    }
}
