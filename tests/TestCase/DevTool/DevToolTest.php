<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\DevTool;

use Cake\Core\Configure;
use Crustum\InertiaCakephp\DevTool\DevTool;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;

/**
 * DevTool test.
 */
class DevToolTest extends InertiaTestCase
{
    /**
     * Reset config.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Configure::delete('InertiaCakephp.devtools');
        DevTool::setRecorder(null);

        parent::tearDown();
    }

    /**
     * Explicit config takes precedence over debug mode.
     *
     * @return void
     */
    public function testExplicitConfigTakesPrecedenceOverDebug(): void
    {
        Configure::write('InertiaCakephp.devtools.enabled', true);
        Configure::write('debug', false);
        $this->assertTrue(DevTool::enabled());

        Configure::write('InertiaCakephp.devtools.enabled', false);
        Configure::write('debug', true);
        $this->assertFalse(DevTool::enabled());
    }

    /**
     * Defaults to debug mode when unconfigured.
     *
     * @return void
     */
    public function testDefaultsToDebugModeWhenUnconfigured(): void
    {
        Configure::delete('InertiaCakephp.devtools.enabled');

        Configure::write('debug', true);
        $this->assertTrue(DevTool::enabled());

        Configure::write('debug', false);
        $this->assertFalse(DevTool::enabled());
    }

    /**
     * No recorder is resolved for an excluded path.
     *
     * @return void
     */
    public function testNoRecorderIsResolvedForAnExcludedPath(): void
    {
        Configure::write('InertiaCakephp.devtools.enabled', true);
        Configure::write('InertiaCakephp.devtools.except', ['health']);

        $this->assertNotNull(DevTool::recorder());
        $this->assertNotNull(DevTool::recorder($this->makeRequest('/dashboard')));
        $this->assertNull(DevTool::recorder($this->makeRequest('/health')));
    }

    /**
     * No recorder is resolved when devtools is disabled.
     *
     * @return void
     */
    public function testNoRecorderIsResolvedWhenDisabled(): void
    {
        Configure::write('InertiaCakephp.devtools.enabled', false);

        $this->assertNull(DevTool::recorder());
        $this->assertNull(DevTool::recorder($this->makeRequest('/dashboard')));
    }

    /**
     * String except patterns are honoured.
     *
     * @return void
     */
    public function testStringExceptPatternsAreHonoured(): void
    {
        Configure::write('InertiaCakephp.devtools.enabled', true);
        Configure::write('InertiaCakephp.devtools.except', ['admin/*', 42, null]);

        $this->assertFalse(DevTool::enabledForRequest($this->makeRequest('/admin/users')));
        $this->assertTrue(DevTool::enabledForRequest($this->makeRequest('/dashboard')));
    }
}
